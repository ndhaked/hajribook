# Hajri Book — API Contract (v2 draft)

The contract between the mobile app and the backend. **The backend team builds the API (and a
Postman collection) from this document.** Until it's live, the app runs against a local mock
that follows this file. Behaviour is in
`docs/APP_FLOW_AND_LOGIC.md`; open items are in `docs/OPEN_QUESTIONS.md`.

> **Living document.** When the backend team confirms or changes an endpoint, update this
> file **and** the matching types in `src/services/api/types.ts` in the same PR. Add a row to
> the changelog at the bottom.

---

## 1. Conventions

| Item | Rule |
|---|---|
| Base URL | `Config.API_URL` from `.env`, e.g. `https://api.example.com/v1` |
| Format | JSON, UTF‑8. `Content-Type: application/json` (multipart only for uploads) |
| Auth | `Authorization: Bearer <accessToken>` on every endpoint except those marked 🔓 |
| Device header | `X-Device-Id: <uuid>` (generated once per install) on every call |
| Language header | `Accept-Language: hi` or `en` on every call. Use it for the language of OTP emails |
| App version header | `X-App-Version: 1.0.0 (42)`. Reserved; the v1 app doesn't send it yet, so don't require it |
| IDs | UUIDv7 strings. The device makes the IDs for synced rows |
| Dates | `YYYY-MM-DD` (local calendar date, no timezone). Months `YYYY-MM` |
| Timestamps | epoch milliseconds (number) |
| Money | integer rupees |
| Mobile | 10 digits, no `+91`, matches `^[6-9]\d{9}$` |
| Email | lowercase, trimmed |

### 1.1 Envelope
Every response, success or error, uses the envelope `apiClient` already unwraps:

```json
{ "success": true, "data": { } }
```
```json
{
  "success": false,
  "error": {
    "code": "VALIDATION_FAILED",
    "message": "Human readable (English)",
    "fields": { "email": ["Enter a valid email address"] },
    "retryAfter": 30
  }
}
```

- The app maps `error.code` to an i18n key (§9). `message` is only for logs.
- `fields` (per‑field messages) and `retryAfter` (seconds) are optional.
- **Extra error data goes inside `error`, next to `code`**, never at the top level. The endpoints below name their extras, for example:

```json
{ "success": false, "error": { "code": "EMAIL_NOT_VERIFIED", "message": "…", "challenge": { "...": "OtpChallenge" } } }
{ "success": false, "error": { "code": "ACCOUNT_REJECTED", "message": "…", "reason": "Documents not clear" } }
{ "success": false, "error": { "code": "OTP_INVALID", "message": "…", "fields": { "otp": ["Wrong code"] }, "attemptsLeft": 3 } }
```

### 1.2 HTTP status
`200` ok · `201` created · `400` validation · `401` token missing/expired · `403` not allowed / account state · `404` not found · `409` conflict (taken, duplicate) · `410` sync cursor too old · `413` file too large · `415` wrong file type · `422` business rule · `429` rate limited · `5xx` server.

**401 on a signed‑in call** (anything outside `/auth/*`) uses code `TOKEN_EXPIRED` (expired or invalid access token, or the account no longer exists). The app then calls `/auth/refresh` once. If that fails, it logs out. A 401 from `/auth/*` (wrong password, for example) is shown as a normal error.

**Codes used by more than one endpoint:** `VALIDATION_FAILED` 400 (with `fields`) · `TOKEN_EXPIRED` 401 · `FORBIDDEN` 403 (wrong role or not your record) · `CONTRACTOR_NOT_ACTIVE` 403 (contractor endpoints before admin approval) · `NOT_FOUND` 404 · `RATE_LIMITED` 429 (with `retryAfter`).

### 1.3 Shared objects

```ts
Session {
  accessToken: string;          // JWT, ~15 min
  refreshToken: string;         // opaque, 30 days, rotated on each refresh
  expiresAt: number;            // access token expiry, epoch ms
  role: 'contractor' | 'worker';
  account: Account;
}

Account {
  id: string;
  name: string;
  mobile: string;
  email: string | null;         // always set for contractors; optional for workers
  emailVerified: boolean;
  photoUrl: string | null;
  village: string | null; city: string | null; district: string | null;
  state: string | null; pincode: string | null;
  roles: ('contractor' | 'worker')[];
  contractor: {                 // present when roles includes 'contractor'
    id: string;
    status: 'pending_admin' | 'active' | 'rejected' | 'suspended';
    rejectReason: string | null;
  } | null;
}

OtpChallenge {
  challengeId: string;          // pass back to the verify call
  emailMasked: string;          // "ra•••@gmail.com"
  expiresAt: number;
  resendAfter: number;          // epoch ms when Resend is allowed
  devOtp?: string;              // staging only, never in production: the code itself, so QA needs no inbox
}

Paginated<T> {
  items: T[];
  page: number;                 // 1-based
  pageSize: number;
  total: number;
}
```

Synced row shapes (`WorkerRow`, `LinkRequestRow`, …) are defined in §4.1, with full examples there.

---

## 2. Auth 🔓

### 2.1 `POST /auth/signup` 🔓
Starts a signup. With an email, it sends an OTP and creates nothing usable until it's verified.
A **worker without email** is created straight away (no OTP).

Request
```json
{
  "role": "contractor",
  "name": "Ramji Prajapat",
  "mobile": "9876543210",
  "email": "ramji.prajapat@gmail.com",
  "password": "Hajri2026",
  "contractor": { "trade": "Civil contractor", "firstSiteName": "Shanti Nagar, Block B" }
}
```
`contractor` is required when `role` is `contractor`; omit it for `worker`.
`email` is required for `contractor`, optional (omit or `null`) for `worker`.
`password`: 6–64 characters, any mix.

Response `201`, one of:
```json
{ "challenge": { "...": "OtpChallenge" }, "session": null }
```
```json
{ "challenge": null, "session": { "...": "Session" }, "worker": { "pendingLinks": 1, "activeLinks": 0 } }
```
The second shape is only for a worker without email. Mobile matching (flow §10.2) has already run.

Errors: `VALIDATION_FAILED` 400 · `MOBILE_TAKEN` 409 · `EMAIL_TAKEN` 409 · `ACCOUNT_EXISTS_OTHER_ROLE` 409 **[OQ‑12]** · `RATE_LIMITED` 429

### 2.2 `POST /auth/signup/verify` 🔓
Request
```json
{ "challengeId": "0192…", "otp": "482913" }
```
Response `200`
```json
{
  "session": { "...": "Session" },
  "worker": { "pendingLinks": 1, "activeLinks": 0 }
}
```
- Contractor: `session.account.contractor.status = "pending_admin"`. The first site is created on the server.
- Worker: the server has already matched the mobile and created `LinkRequest`s (flow §10.2). `worker` is `null` for contractors.

Errors: `OTP_INVALID` 400 (`error.attemptsLeft`) · `OTP_EXPIRED` 400 · `OTP_LOCKED` 429 · `CHALLENGE_NOT_FOUND` 404 · `MOBILE_TAKEN` / `EMAIL_TAKEN` 409 (someone else finished signing up with it first)

### 2.3 `POST /auth/otp/resend` 🔓
Request `{ "challengeId": "0192…" }` → `200 OtpChallenge` (same id, new code)
Errors: `RESEND_TOO_SOON` 429 (`retryAfter` in seconds) · `RATE_LIMITED` 429

### 2.4 `POST /auth/login` 🔓
Request
```json
{ "role": "contractor", "mobile": "9876543210", "password": "Hajri2026" }
```
Response `200` → `Session`

**A contractor waiting for admin approval logs in successfully.** This is a normal `200 Session`, not an error. The app reads `account.contractor.status === "pending_admin"` and opens the awaiting screen. Don't return an error code for this case.

Errors:

| Code | HTTP | Extra in `error` | App does |
|---|---|---|---|
| `INVALID_CREDENTIALS` | 401* | — | `loginErr` |
| `EMAIL_NOT_VERIFIED` | 403 | `challenge: OtpChallenge` (OTP re‑sent) | open `signupOtp`. *Optional:* only possible if the backend stores accounts before the OTP is verified. With §2.1 as written (nothing is created until verified), it never happens; the app handles it either way |
| `ACCOUNT_REJECTED` | 403 | `reason` | `blocked` |
| `ACCOUNT_SUSPENDED` | 403 | `reason` | `blocked` |
| `ROLE_NOT_ENABLED` | 403 | — | `errRole` |
| `TOO_MANY_ATTEMPTS` | 429 | `retryAfter` | `errTooMany` |

\* The client must **not** treat a 401 from `/auth/login` as session expiry (skip `unauthorizedHandler` for `/auth/*`).

Limit: 5 wrong passwords per mobile per 15 min → `TOO_MANY_ATTEMPTS`.

### 2.5 `POST /auth/refresh` 🔓
Request `{ "refreshToken": "…" }` → `200 Session` (new access **and** refresh token)
Errors: `REFRESH_INVALID` 401 → app logs out.
The app refreshes when an access token expires within 60 s, and once on a `401 TOKEN_EXPIRED`, queuing calls made while the refresh is in flight.

### 2.6 `POST /auth/logout`
Request `{ "refreshToken": "…" }` → `200 {}`. Revokes that refresh token.

### 2.7 `GET /auth/me`
Response `200` → `Account`. Used by the awaiting screen ("Check again") and on app start.

### 2.8 Forgot password 🔓
**`POST /auth/password/forgot`**
```json
{ "role": "worker", "channel": "mobile", "identifier": "9812345601" }
```
`channel` is `mobile` or `email`; the OTP **always goes to the account's email**.
Response `200`
```json
{ "challenge": { "...": "OtpChallenge" } }
```
or `{ "challenge": null, "noEmail": false }` when no account matches **[OQ‑2]** → app shows `errNoAcc` / `errNoAccE`;
or `{ "challenge": null, "noEmail": true }` when the account has no email → app shows `noEmailReset` and offers the access code (§2.10).

**`POST /auth/password/forgot/verify`**
`{ "challengeId": "…", "otp": "123456" }` → `200 { "resetToken": "…", "expiresAt": 0 }` (15 min). Errors as in §2.2.

**`POST /auth/password/reset`**
`{ "resetToken": "…", "newPassword": "NewPass1" }` → `200 {}`. Revokes all refresh tokens.
Errors: `RESET_TOKEN_INVALID` 400 · `VALIDATION_FAILED` 400 (`fields.newPassword`)

### 2.9 Change password
**`POST /auth/password/change`**
`{ "currentPassword": "…", "newPassword": "…" }` → `200 { "session": Session }` (fresh tokens; other sessions revoked)
Errors: `CURRENT_PASSWORD_WRONG` 400 · `VALIDATION_FAILED` 400

**`POST /auth/password/change/otp`** (signed in) → `200 OtpChallenge` to the account's email.
Then `/auth/password/forgot/verify` → `/auth/password/reset` as above. After reset the app calls `/auth/refresh` (if it fails, it logs in again).
Errors: `NO_EMAIL` 422 → `noEmail`.

### 2.10 Access code 🔓
The worker redeems a 6‑digit code a contractor generated (§5.3a; flow §5.8). Two calls: check, then claim.

**Step 1: check the code.** `POST /auth/access-code/redeem` 🔓
Request
```json
{ "mobile": "9812345601", "code": "731904" }
```
Response `200`
```json
{ "redeemToken": "…", "expiresAt": 0, "accountExists": true, "canSetPassword": true,
  "name": "Ramesh Yadav", "contractorName": "Ramji Prajapat" }
```
`name` is always a string: the account's name if the account exists, otherwise the name the contractor saved for this worker. The app pre‑fills it.
`canSetPassword` is `false` when the account has a verified email or approved links to other (previous) contractors.

**Step 2: claim the account.** `POST /auth/access-code/claim` 🔓
Request
```json
{ "redeemToken": "…", "name": "Ramesh Yadav", "password": "ramesh1", "email": null }
```
`name` and `password` are required when the account doesn't exist yet. `password` is ignored when `canSetPassword` is `false`.
Response `200` → `{ "session": Session | null, "linked": true }`. `session` is `null` when the password wasn't set (the worker then logs in normally).
On a password reset, all old sessions of that account are revoked.

Errors: `CODE_INVALID` 400 (bad, expired or used) → `errCode` · `TOO_MANY_ATTEMPTS` 429 (5 / mobile / hour)

---

## 3. Profile

### 3.1 `GET /me/profile` → `Account`

### 3.2 `PATCH /me/profile`
Any subset of:
```json
{ "name": "…", "photoUrl": "https://…", "village": "…", "city": "…", "district": "…", "state": "…", "pincode": "302001" }
```
→ `200 Account`. `mobile` and `email` aren't accepted here.
Errors: `VALIDATION_FAILED` (`fields.pincode` → `errPincode`)

### 3.3 Change email
`POST /me/email/change` `{ "newEmail": "x@y.com" }` → `200 OtpChallenge` (sent to the **new** address). Errors: `EMAIL_TAKEN` 409
`POST /me/email/verify` `{ "challengeId": "…", "otp": "…" }` → `200 Account`

### 3.4 `POST /uploads/photo` (multipart)
Field `file`: JPEG, ≤ 300 KB (the app sends at most 200×200 px, JPEG quality 0.8). Optional field `purpose`: `account` | `worker`.
→ `201 { "url": "https://cdn…/abc.jpg" }`
Errors: `FILE_TOO_LARGE` 413 · `UNSUPPORTED_TYPE` 415

### 3.5 Account deletion (OQ‑21, flow §5.9)
Google Play requires users to be able to delete their account in the app **and** through a web page. The backend team builds the web page (for example `https://<domain>/delete-account`): log in with mobile + password, confirm, then call the same logic as below.

**`POST /me/delete`**
Request
```json
{ "password": "Hajri2026" }
```
Response `200`
```json
{ "deleted": true }
```
**Deletion is immediate for both roles and can't be undone.** There's no grace period and no cancel. After the `200`, the app wipes local data and goes to Login.

Deleting the account deletes all its roles. A person who is both contractor and worker (OQ‑12) loses both. Every case below also deletes the account's sessions, refresh tokens, OTP challenges and access codes, and frees the mobile and email to sign up again.

**Worker account.** On the server, in one transaction:
- On every contractor's worker row linked to this account: `linkStatus → "unclaimed"`, `accountId → null`, and a new `rev`. **The worker row, attendance and money stay**, because they are the contractor's records. `active`, `leftAt` and `leftBy` don't change.
- Pending link requests for this account become `rejected` (new `rev`).

**Contractor account.** On the server, in one transaction, delete:
- the contractor account, settings and sites;
- the worker rows, attendance, transactions and link requests;
- access codes and pending invites.

After that, each of those workers' mobiles is free for other contractors, and linked workers no longer see this contractor in `/worker/contractors`. Other devices logged in as this contractor get `401` on their next call. The app then logs out and wipes local data.

Data in server backups must expire within the backup retention period. State that period in the privacy policy.

Errors: `CURRENT_PASSWORD_WRONG` 400 · `RATE_LIMITED` 429

---

## 4. Contractor sync

Every contractor‑owned record goes through these two endpoints, so the app works offline. The caller must be a contractor with status `active` (else `403 CONTRACTOR_NOT_ACTIVE`).

### 4.1 Synced tables & row shapes
Common fields on every row: `id`, `updatedAt` (ms), `deleted` (bool). `rev` comes back from the server only.

| `table` | Fields (besides the common ones) | Notes |
|---|---|---|
| `settings` | `trade`, `otMultiplier` (1 \| 1.5 \| 2) | One row; `id` = contractorId |
| `sites` | `name` | Delete is rejected with `SITE_IN_USE` if referenced |
| `workers` | `name`, `mobile`, `skill`, `wage`, `join`, `idref`, `active`, `photoUrl`, `siteId`, *(read‑only:)* `linkStatus`, `accountId`, `leftAt`, `leftBy` | Unique `(contractorId, mobile)` among non‑deleted rows |
| `attendance` | `workerId`, `siteId`, `date`, `status` (P\|A\|H), `ot` (0–12), `remark` (≤ 200), `wage`, `otMultiplier` | Unique `(workerId, date)` |
| `transactions` | `kind` (adv\|pay), `workerId`, `siteId`, `date`, `amount` (> 0), `note` (≤ 200) | `kind` and `workerId` can't change after create |
| `linkRequests` | `workerId`, `accountName`, `mobile`, `status`, `createdAt` | **Pull only.** Changed through §5.3 |

`WorkerRow` and `LinkRequestRow` mean one row of the `workers` / `linkRequests` table as the server returns it, including `rev`.

`WorkerRow` example:
```json
{
  "id": "0192f1a0-7c3e-7a10-9b1d-2f6c1e0a4b11",
  "name": "Ramesh Yadav", "mobile": "9812345601", "skill": "mason",
  "wage": 800, "join": "2025-04-01", "idref": "", "active": true,
  "photoUrl": null, "siteId": "0192f19f-0000-7000-8000-000000000001",
  "linkStatus": "active", "accountId": "0192f000-…", "leftAt": null, "leftBy": null,
  "updatedAt": 1761300000000, "deleted": false, "rev": 88121
}
```
- `linkStatus`: `unclaimed` (no app account linked) · `pending` (worker asked, contractor hasn't answered) · `active` · `rejected`.
- `leftBy`: `worker` (the worker switched off "Working here") · `admin` (released by support) · `null`.
- The server sets `linkStatus`, `accountId`, `leftAt`, `leftBy` and `rev`. If the app sends them in a push, the server ignores them.

`LinkRequestRow` example:
```json
{
  "id": "0192f2b0-…", "workerId": "0192f1a0-7c3e-7a10-9b1d-2f6c1e0a4b11",
  "accountName": "Ramesh Yadav", "mobile": "9812345601",
  "status": "pending", "createdAt": 1761290000000,
  "updatedAt": 1761290000000, "deleted": false, "rev": 88119
}
```
`status`: `pending` · `approved` · `rejected`. `accountName` is the name the worker signed up with, which can differ from the contractor's `name` for that worker.

### 4.2 `POST /sync/push`
Request
```json
{
  "changes": [
    { "table": "attendance", "op": "upsert", "row": {
        "id": "0192f1a0-…", "workerId": "0192…", "siteId": "0192…", "date": "2026-10-24",
        "status": "P", "ot": 2, "remark": "", "wage": 800, "otMultiplier": 1.5,
        "updatedAt": 1761300000000, "deleted": false } },
    { "table": "transactions", "op": "delete", "row": { "id": "0192…", "updatedAt": 1761300005000, "deleted": true } }
  ]
}
```
Max 200 changes per call. A `delete` is a tombstone (`deleted:true`); the server keeps it.

Response `200`
```json
{
  "serverTime": 1761300006000,
  "results": [
    { "table": "attendance", "id": "0192f1a0-…", "status": "applied", "rev": 88121 },
    { "table": "attendance", "id": "0192aaaa-…", "status": "merged", "rev": 88122,
      "winnerId": "0192bbbb-…", "serverRow": { } },
    { "table": "transactions", "id": "0192…", "status": "stale", "serverRow": { } },
    { "table": "workers", "id": "0192…", "status": "rejected",
      "error": { "code": "DUPLICATE_MOBILE", "message": "…" } }
  ]
}
```

| `status` | Meaning | App does |
|---|---|---|
| `applied` | saved | drop the outbox row if unchanged since it was sent; store `rev` |
| `merged` | the same `(workerId,date)` existed under another id; LWW applied | replace the local id with `winnerId`, store `serverRow` |
| `stale` | the server copy has a newer `updatedAt` | overwrite local with `serverRow` |
| `rejected` | breaks a rule | keep it queued, show it in the sync card |

Rejection codes: `MOBILE_ASSOCIATED` (creating, re‑activating or changing the mobile of a worker who is active with another contractor), `WORKER_LEFT` (attendance after the worker's `leftAt`, or re‑activating a worker who left on their own), `SETTLED_PERIOD` (an attendance change to `wage`/`otMultiplier` on a date ≤ the worker's latest payment date), `DUPLICATE_MOBILE`, `SITE_IN_USE`, `LAST_SITE`, `WORKER_HAS_RECORDS` (deleting a worker with data), `MOBILE_LOCKED` (mobile edit on a linked worker), `INVALID_REFERENCE` (unknown worker/site), `IMMUTABLE_FIELD`, `VALIDATION_FAILED`, `FORBIDDEN` (row belongs to another contractor).

Server rules: last‑write‑wins on `updatedAt`, clamped to ≤ serverTime + 5 min. The whole call is never rejected because of one bad row.

### 4.3 `GET /sync/pull?cursor=<rev>&limit=500`
`limit`: default 500, maximum 1000. Only rows of the calling contractor are returned.
`cursor` is `0` for a full download ("Retrieve from cloud", first login on a device).

Response `200`
```json
{
  "changes": [
    { "table": "sites", "rev": 88100, "row": { "id": "…", "name": "Green Valley Tower", "updatedAt": 0, "deleted": false } },
    { "table": "linkRequests", "rev": 88119, "row": { "id": "…", "workerId": "…", "accountName": "Ramesh Yadav",
        "mobile": "9812345601", "status": "pending", "createdAt": 0, "updatedAt": 0, "deleted": false } }
  ],
  "cursor": 88122,
  "hasMore": false,
  "serverTime": 1761300006000
}
```
Rows come in `rev` order. Tombstones are kept ≥ 90 days. If the device's cursor is older than that, the server returns `410 CURSOR_EXPIRED` → the app does a full pull from 0.

---

## 5. Network & links (contractor, online only)

### 5.1 `GET /people/lookup?mobile=9812345699`
Called before adding a worker, changing a worker's mobile, or turning an inactive worker back on.
```json
{ "exists": true, "firstName": "Deepak", "district": "Jaipur", "hasEmail": true, "associated": false, "alreadyMine": false }
```
- `exists`: an app **Account** has this mobile (`firstName`, `district`, `hasEmail` only when true).
- `hasEmail`: that account has an email, so the contractor can link it now with an OTP (§5.2). When `false`, the app offers "Save without linking" and an app access code instead.
- `associated`: **another** contractor has this mobile as an **active, non‑deleted** worker, whether or not the person has an account. When `true`, the app shows `errAssociated` and blocks the save. The other contractor is never identified.
- `alreadyMine`: I already have a row with this mobile (the app shows `errDup`).

`{ "exists": false, "associated": false, "alreadyMine": false }` for an unknown number. Limit 30/hour per contractor → `RATE_LIMITED`.

**Server rule (also enforced on `/sync/push`):** at most one worker row per mobile with `active=true` and `deleted=false`, across all contractors. Creating or activating a second one is rejected with `MOBILE_ASSOCIATED`.

### 5.2 Invite a registered worker (contractor adds them)
**`POST /links/invite`**
```json
{ "worker": { "id": "0192…", "name": "Deepak Meena", "mobile": "9812345699", "skill": "helper",
              "wage": 550, "join": "2026-10-24", "idref": "", "active": true, "siteId": "0192…",
              "photoUrl": null, "updatedAt": 1761300000000 } }
```
→ `200 { "inviteId": "…", "challenge": OtpChallenge }` (OTP goes to the **worker's** email)
Errors: `NOT_REGISTERED` 404 (just save it through sync) · `DUPLICATE_MOBILE` 409 · `MOBILE_ASSOCIATED` 409 · `NO_EMAIL` 422 (the worker's account has no email) · `RATE_LIMITED` 429

`POST /links/invite/verify` errors: `NOT_FOUND` 404 (invite unknown or expired) · the OTP errors of §2.2 · `MOBILE_ASSOCIATED` 409 (another contractor added them meanwhile).

**`POST /links/invite/verify`** `{ "inviteId": "…", "otp": "…" }`
→ `201 { "row": WorkerRow }` with `linkStatus:"active"`, `rev`. The app inserts it locally (no outbox entry needed).

### 5.3 Approve / reject worker requests
`GET /links/requests?status=pending` → `200 { "items": [LinkRequestRow & { "worker": { "id","name","skill","wage" } }] }` *(optional: the app reads requests from `/sync/pull` (`linkRequests` table) and doesn't call this. Build it only if the admin panel or a web view needs it.)*
`POST /links/requests/{id}/approve` → `200 { "request": LinkRequestRow, "worker": WorkerRow }`
`POST /links/requests/{id}/reject` → `200 { "request": LinkRequestRow, "worker": WorkerRow }`
`POST /workers/{workerId}/allow-access` (re‑approve a rejected one) → `200 { "worker": WorkerRow }`
Errors: `REQUEST_NOT_FOUND` 404 · `REQUEST_CLOSED` 409

Reject also flags an account that has **no verified email**, so the real owner of the mobile can reclaim it with an access code.

### 5.3a `POST /workers/{workerId}/access-code`
Contractor generates an app access code for one of their worker rows (it must already be synced).
→ `201 { "code": "731904", "expiresAt": 1761301800000 }` (30 min; cancels any earlier code for this row)
Errors: `NOT_FOUND` 404 (row not synced yet → app syncs first) · `RATE_LIMITED` 429 (10 / hour / contractor)

### 5.4 ~~`GET /conflicts`~~ — removed
A worker can only be active with one contractor at a time, so cross‑contractor attendance conflicts can't happen.

---

## 6. Worker (read‑only)

Caller must have the `worker` role.

### 6.1 `GET /worker/contractors`
```json
{
  "current": {
    "linkId": "0192…", "status": "active",
    "contractor": { "name": "Ramji Prajapat", "trade": "Civil contractor" },
    "skill": "mason", "wage": 800, "siteName": "Shanti Nagar, Block B",
    "balance": 4200, "firstDate": "2025-04-01", "lastDate": "2026-10-24",
    "leftBy": null, "updatedAt": 1761300000000
  },
  "previous": [
    { "linkId": "0192…", "status": "active",
      "contractor": { "name": "Mohan Builders", "trade": "Builder" },
      "skill": "mason", "wage": 700, "siteName": "Green Valley Tower",
      "balance": 0, "firstDate": "2025-01-06", "lastDate": "2025-09-30",
      "leftBy": "worker", "updatedAt": 1759000000000 }
  ],
  "pending": [
    { "linkId": "0192…", "status": "pending", "contractor": { "name": "Shree Constructions", "trade": "Builder" },
      "updatedAt": 1761200000000 }
  ],
  "rejected": []
}
```
- `current`: the link whose worker row is **active** (at most one), or `null`.
- `previous`: approved links whose worker row is **inactive**, newest `lastDate` first. Always named.
- `linkId` = the contractor's worker row id.
- **Fields per item.** `linkId`, `status`, `contractor`, `updatedAt` are always present. `current` and `previous` items also have `skill`, `wage`, `siteName`, `balance` (all time, §3), `firstDate`/`lastDate` (first and last attendance date, or `null`), and `leftBy`. `pending`/`rejected` items have no work or money data. **[OQ‑3]** decides whether a pending item shows the contractor's name.
- `leftBy` decides the "Working here" switch on a previous link. With `worker`, the worker can turn it back on (`/rejoin`). With `admin` or `null` (the contractor made them inactive), the switch is locked.

### 6.1a "Working here" switch (flow §10.4)
**`POST /worker/links/{linkId}/leave`**: switch off. Allowed only for the `current` link.
→ `200 { "linkId": "…", "active": false, "leftAt": "2026-10-25" }`. The contractor's worker row becomes `active=false`, `leftAt=today`, `leftBy='worker'` and gets a new `rev` (history kept). The mobile is free for another contractor.

**No notification API is needed.** The contractor's app receives the changed row on its next `/sync/pull`. When it sees `leftBy` turn to `worker`, the app shows its own `workerLeft` banner. Push notifications aren't part of v1.
Errors: `NOT_CURRENT` 409

**`POST /worker/links/{linkId}/rejoin`**: switch back on. Allowed only for a link the worker left themselves (`leftBy='worker'`).
→ `200 { "linkId": "…", "active": true }`. Clears `leftAt`/`leftBy` and bumps the row's `rev`; the contractor's app picks it up on the next pull.
Errors: `MOBILE_ASSOCIATED` 409 (active with another contractor → `errAssociatedSelf`) · `NOT_LEFT_BY_WORKER` 409

Server rules after a leave:
- An attendance push for that worker with `date > leftAt` is rejected with `WORKER_LEFT`.
- A contractor push setting `active=true` on a row with `leftBy='worker'` is rejected with `WORKER_LEFT`.
- Advances and payments are still accepted (to settle the balance).

### 6.2 `GET /worker/links/{linkId}/month?month=2026-10`
```json
{
  "month": "2026-10",
  "worker": { "skill": "mason", "wage": 800, "mobile": "9812345601", "join": "2025-04-01" },
  "contractor": { "name": "Ramji Prajapat", "otMultiplier": 1.5 },
  "sites": [ { "id": "…", "name": "Shanti Nagar, Block B", "code": "SN" } ],
  "attendance": [ { "date": "2026-10-01", "siteId": "…", "status": "P", "ot": 2, "remark": "", "wage": 800, "otMultiplier": 1.5 } ],
  "advances":  [ { "id": "…", "date": "2026-10-05", "amount": 1000, "note": "" } ],
  "payments":  [ { "id": "…", "date": "2026-10-01", "amount": 18400, "note": "Sept settlement" } ],
  "totals": { "p": 20, "h": 2, "a": 1, "ot": 14, "earned": 18900, "advance": 1000, "paid": 18400,
              "monthNet": -500, "days": 21 },
  "perSite": [ { "siteId": "…", "days": 21, "earned": 18900 } ],
  "balance": 4200,
  "updatedAt": 1761300000000
}
```
Works for the `current` link and for `previous` links (read‑only history). `contractor.name` is always included so the app can label the screen.
Totals use the formulas in flow §3 (round once per period). Site `code` uses the Hajri Card rule.
Errors: `LINK_NOT_APPROVED` 403 · `NOT_FOUND` 404

### 6.3 ~~`GET /worker/summary`~~ — removed
The "All contractors" mode is removed (one contractor at a time).

The worker's salary‑slip CSV and Hajri Card PNG are built on the device from §6.2.

---

## 7. Admin (web panel, not called by the mobile app)

**Full spec, including screens, requests, responses, roles and rules: [`docs/ADMIN_PANEL.md`](ADMIN_PANEL.md) §9.** That file is the contract for `/admin/*`. Summary:

| Area | Endpoints |
|---|---|
| Admin auth (separate admin accounts and tokens) | `POST /admin/auth/login` · `/refresh` · `/logout` · `GET /admin/auth/me` |
| Dashboard | `GET /admin/stats` |
| Contractors | `GET /admin/contractors` · `GET /admin/contractors/{id}` · `POST …/{id}/approve` · `/reject {reason}` · `/suspend {reason}` · `/reactivate` |
| Accounts | `GET /admin/accounts` · `GET /admin/accounts/{id}` · `POST …/{id}/logout` · `POST …/{id}/delete {reason, confirmMobile}` |
| Workers | `GET /admin/workers?mobile=` · `POST /admin/workers/release {mobile, reason}` (sets `active=false`, `leftBy='admin'`; that contractor may re‑activate later, subject to the association check) |
| Audit | `GET /admin/audit` |

The public **delete‑account web page** (Google Play requirement) is part of the admin panel web app. It uses the app endpoints `/auth/login` and `/me/delete`.

### 7.1 Testing without the admin panel (dev / staging only)
- Env flag `AUTO_APPROVE_CONTRACTORS=true`: contractors become `active` right after the email OTP.
- `POST /dev/contractors/{id}/approve` and `POST /dev/contractors/{id}/reject {reason}`, protected by header `X-Dev-Key: <secret>`.
- `GET /dev/otp/latest?email=` → `{ "otp": "482913" }`, so QA can test without reading the inbox.

None of these may exist in production builds of the server. The app never calls them; QA uses Postman.

---

## 8. Limits & security

| What | Limit |
|---|---|
| Login | 5 wrong tries / mobile / 15 min |
| OTP send | 30 s between sends; 5 / hour / account; 20 / day / IP |
| OTP verify | 5 tries per code, then `OTP_LOCKED` |
| OTP lifetime | 10 min. Reset token 15 min |
| `/people/lookup` | 30 / hour / contractor |
| Push | 200 changes per call; body ≤ 1 MB |
| Passwords | bcrypt/argon2 on the server; 6–64 characters, any mix |
| Access codes | 6 digits, 30 min, single use; 5 wrong tries / mobile / hour; 10 generated / hour / contractor |
| Tokens | Access JWT 15 min. Refresh 30 days, rotated; reusing an old refresh token revokes the whole family |
| Scope | Every contractor query filters by the caller's `contractorId`. Worker endpoints only return `active` links of the caller's account |

---

## 9. Error code → i18n key

| `error.code` | i18n key |
|---|---|
| `VALIDATION_FAILED` | field‑specific (`errName`, `errMobile`, `errEmail`, `errPassword`, `errPincode`, `errAmt`, `errWage`) |
| `INVALID_CREDENTIALS` | `loginErr` |
| `MOBILE_TAKEN` | `errMobileTaken` |
| `EMAIL_TAKEN` | `errEmailTaken` |
| `ACCOUNT_EXISTS_OTHER_ROLE` | `errHasAccount` |
| `ACCOUNT_REJECTED`, `ACCOUNT_SUSPENDED` | `errBlocked` |
| `ROLE_NOT_ENABLED` | `errRole` |
| `TOO_MANY_ATTEMPTS`, `RATE_LIMITED`, `RESEND_TOO_SOON`, `OTP_LOCKED` | `errTooMany` |
| `OTP_INVALID`, `OTP_EXPIRED` | `errOtp` |
| `CURRENT_PASSWORD_WRONG` | `errCurPass` |
| `DUPLICATE_MOBILE` | `errDup` |
| `SITE_IN_USE` / `LAST_SITE` | `errSiteInUse` / `errLastSite` |
| `WORKER_HAS_RECORDS` | `delWorkerHasData` |
| `MOBILE_LOCKED` | `mobileLocked` |
| `SETTLED_PERIOD` | `errSettled` |
| `MOBILE_ASSOCIATED` | `errAssociated` (contractor), `errAssociatedSelf` (worker rejoin), `notAddedAssoc` (sync rejection) |
| `WORKER_LEFT` | `leftLocked` (a rejected attendance push is dropped on the device instead, flow §10.4) |
| `CODE_INVALID` | `errCode` |
| `NO_EMAIL` | `noEmail` || `NETWORK`, `TIMEOUT` (client side) | `needNet` |
| `CHALLENGE_NOT_FOUND` | `errOtp` |
| `TOKEN_EXPIRED` | not shown: refresh, or log out (§1.2) |
| `CURSOR_EXPIRED` | not shown: the app does a full pull from 0 |
| anything else (`RESET_TOKEN_INVALID`, `NOT_CURRENT`, `NOT_LEFT_BY_WORKER`, `REQUEST_CLOSED`, `LINK_NOT_APPROVED`, `NOT_FOUND`, `FORBIDDEN`, 5xx …) | `errGeneric` "Something went wrong. Try again." |

---

## 10. Changelog

| Date | Version | Change |
|---|---|---|
| 2026‑10‑24 | v2 draft | First contract: signup/password/email OTP, admin approval, link requests, sync push/pull with tombstones, worker read endpoints |
| 2026‑10‑31 | v2 draft 8 | Admin API moved to `docs/ADMIN_PANEL.md` and extended: admin auth, stats, contractor detail, reactivate, accounts search/detail/logout/delete, worker lookup, audit log |
| 2026‑10‑31 | v2 draft 7 | Checked against the app and the mock, endpoint by endpoint. Added: shared error codes and the `TOKEN_EXPIRED` rule (§1.2); `devOtp` (staging only); `hasEmail` in `/people/lookup`; `NO_EMAIL` on invite; full item shape of `/worker/contractors` (`leftBy`, `firstDate`, `lastDate`, `skill`… on current and previous); `name` always a string in access‑code check; pull `limit` max 1000; `MOBILE_TAKEN`/`EMAIL_TAKEN` on signup verify. Marked optional: `X-App-Version`, `EMAIL_NOT_VERIFIED`, `GET /links/requests`. App now shows `errBlocked` for rejected/suspended logins |
| 2026‑10‑31 | v2 draft 6 | OQ‑21 decided: account deletion `POST /me/delete`. Immediate for both workers and contractors (no grace period, no cancel) |
| 2026‑10‑25 | v2 draft 5 | Clarified only, no behaviour change: extra error fields live inside `error`; pending‑approval login is a normal `200`; `Paginated<T>`, `WorkerRow` and `LinkRequestRow` defined with examples; access‑code steps given their own paths; photo quality 0.8; "worker left" arrives through sync (no notification API). Added placeholder `DELETE /me` (§3.5, OQ‑21) |
| 2026‑10‑25 | v2 draft 4 | "Working here" switch: `/worker/links/{id}/leave` + `/rejoin`, `leftAt`/`leftBy` on worker rows, `WORKER_LEFT` rule, `POST /admin/workers/release` |
| 2026‑10‑25 | v2 draft 3 | One contractor at a time: `associated` in `/people/lookup`, `MOBILE_ASSOCIATED` rule, `/worker/contractors` split into current/previous, `POST /worker/links/{id}/leave`; removed `/conflicts` and `/worker/summary` |
| 2026‑10‑25 | v2 draft 2 | Worker email optional; app access codes (§2.10, §5.3a); `SETTLED_PERIOD` rule; password 6+ chars; dev/staging approval endpoints (§7.1) |
