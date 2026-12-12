# Hajri Book — Admin Panel Spec (v1)

This is the build spec for the **Hajri Book admin panel**, a web app used by the Hajri Book team (not by contractors or workers). It covers every screen, every action, the API each one calls, and the rules behind them. Build the panel from this file alone. The other docs are listed in §13 only for background.

> **Contract owner:** the backend team builds the `/admin/*` API described in §9. If an endpoint here and `docs/API.md` §7 ever disagree, this file wins for `/admin/*`; update both in the same change.

---

## 1. What Hajri Book is (context in 1 minute)

Hajri Book is an Android/iOS app for Indian construction **contractors** (ठेकेदार) to record daily **attendance** (हाज़िरी) of their **workers** (मज़दूर), and the **advances** and **payments** they give them. Workers can also install the app, log in and see their own attendance and money.

- **Contractor:** signs up with name, mobile, email, password, trade and first site name, then verifies the email with an OTP. **An admin must approve the contractor before they can use the app.** This approval is the main job of the panel.
- **Worker:** signs up with name, mobile, password and an optional email. Contractors (not admins) approve workers who want to see their data.
- **A contractor's "book":** sites, workers (the contractor's own list, keyed by mobile), daily attendance, advances and payments. It is written offline on the phone and synced to the server.
- **One contractor at a time:** a worker's mobile can be **active** with only one contractor. Another contractor can't add that number until the first one makes the worker inactive, or the worker leaves (a "Working here" switch in the worker app), or **an admin releases the worker** (§6.4).

## 2. Who uses the panel

| Role | Can do |
|---|---|
| `support` | Everything read‑only, approve/reject contractors, release a worker |
| `admin` | Everything `support` can do, plus suspend/reactivate contractors, force logout, delete accounts |

Admins are **not** app accounts. They live in a separate admin table, with their own login (§9.1). v1 has **no screen to manage admin users**. The backend creates them with a script (name, email, role, initial password).

## 3. Tech and conventions (recommended)

- **Stack:** React 18 + TypeScript + Vite, React Router, TanStack Query, a light component library (e.g. Mantine or shadcn/ui). Desktop‑first, but usable on a phone (support staff check approvals on mobile).
- **Language:** the panel UI is **English only**. User data (names, site names) can be in Hindi (Devanagari); make sure fonts render it (e.g. Mukta or Noto Sans Devanagari).
- **API:** base URL from env (`VITE_API_URL`, e.g. `https://api.example.com/v1`). JSON, same envelope as the app (§9.0).
- **Dates:** the API sends `YYYY-MM-DD` dates and epoch‑millisecond timestamps. Show them in **IST (Asia/Kolkata)**, as "31 Oct 2026, 4:05 pm".
- **Money:** integer rupees. Show with Indian grouping: `₹1,23,456`.
- **Mobile:** 10 digits on the wire. Show as `+91 98765 43210`.
- **Before the backend is ready:** build against a mock (e.g. MSW) that returns the example responses in §9. Keep the mock out of production builds.

## 4. Data the panel shows (glossary)

### 4.1 Account (an app user)
```ts
Account {
  id: string;                     // UUID
  name: string;
  mobile: string;                 // 10 digits, unique across all accounts
  email: string | null;           // always set for contractors; optional for workers
  emailVerified: boolean;
  photoUrl: string | null;
  village, city, district, state, pincode: string | null;
  roles: ('contractor' | 'worker')[];
  contractor: { id: string; status: ContractorStatus; rejectReason: string | null } | null;
}
```

### 4.2 Contractor status
| `status` | Meaning | What the user sees in the app |
|---|---|---|
| `pending_admin` | Signed up and verified the email; waiting for you | "Account under review" screen. Can't use the app |
| `active` | Approved | Full app |
| `rejected` | You rejected the signup (reason required) | Login fails with "not approved / suspended"; the waiting screen shows your reason |
| `suspended` | You blocked an active contractor (reason required) | Logged out everywhere; login fails |

Allowed changes (anything else → `INVALID_STATE` 409):
```
pending_admin ──approve──▶ active
pending_admin ──reject───▶ rejected ──approve──▶ active   (change of mind)
active ──────suspend────▶ suspended ──reactivate──▶ active
```

### 4.3 Worker row (inside a contractor's book) and link status
A contractor's worker row: `name`, `mobile`, `skill`, `wage` (₹/day), `join` (date), `active` (bool), `siteId`, plus server fields:

| Field | Values |
|---|---|
| `linkStatus` | `unclaimed` (no app account linked) · `pending` (worker asked to see data; contractor hasn't answered) · `active` (linked, worker sees data) · `rejected` (contractor said "not my worker") |
| `leftAt` | Date the worker left, or `null` |
| `leftBy` | `worker` (worker switched off "Working here") · `admin` (released by you) · `null` |

**Rule:** at most **one** worker row per mobile may be `active=true`, across all contractors.

### 4.4 Skills
Workers' `skill` is a key such as `mason`, `helper`, `electrician`, `plumber`, `carpenter`, `welder`, `painter`, `tile`, `bar_bender`, `labour`, `other`. Show the key with its first letter capitalised; it's only a label.

## 5. Navigation

```
/login                      Admin login
/                           Dashboard
/contractors?status=…       Contractors list (tabs: Pending · Active · Rejected · Suspended · All)
/contractors/:id            Contractor detail
/accounts?q=…               Search accounts (any role)
/accounts/:id               Account detail
/workers?mobile=…           Worker number lookup (who has this mobile)
/audit                      Audit log (admin role only)
/delete-account             PUBLIC page for users to delete their own account (§8)
```
Left sidebar: Dashboard, Contractors (with a badge = pending count), Accounts, Worker lookup, Audit log. Top bar: the admin's name and role, Logout.

## 6. Screens

### 6.1 Dashboard (`/`)
`GET /admin/stats`. Tiles:
- **Pending approval** (big, clickable → Contractors · Pending). This is the queue.
- Active contractors · Worker accounts · Worker rows · Attendance entries today · New signups (7 days).

Below: the 5 oldest pending contractors (name, mobile, signed up "2 days ago", Approve / Reject buttons inline).

### 6.2 Contractors list (`/contractors`)
`GET /admin/contractors?status=&q=&page=&pageSize=20`. Tabs by status; search box (name, mobile, email).

Columns: Name · Mobile · Email (✓ if verified) · Trade · First site · Signed up · Status chip · Workers (active) · Last sync.

- **Pending tab is sorted oldest first** (first come, first served). Other tabs: newest first.
- Row click → Contractor detail.
- Pending rows have inline **Approve** and **Reject** buttons.

### 6.3 Contractor detail (`/contractors/:id`)
`GET /admin/contractors/{id}`.

- **Header:** name, status chip, mobile, email (verified ✓/✗), trade, address, signed up, approved at, last sync.
- **Actions** (only those allowed for the current status, §4.2):
  - **Approve:** one click with a confirm dialog. Sends the "approved" email.
  - **Reject:** dialog with a **required reason** (min 5 characters, max 300). The reason is emailed to the user and shown in their app, so write it for them, e.g. "Mobile number doesn't match the business documents". Use the user's language if possible.
  - **Suspend** (admin only): required reason. Warn: "They'll be logged out on all phones and can't use the app. Their workers stay linked to them; release workers separately if needed."
  - **Reactivate** (admin only): confirm.
  - **Force logout** (admin only): revokes all sessions; the user must log in again.
  - **Delete account** (admin only): see §6.7.
- **Sites:** name, workers on it, created.
- **Workers** (read‑only table): name, mobile, skill, wage, active, linkStatus, leftBy/leftAt, joined. Search by name or mobile. Clicking a mobile → Worker lookup for that number.
- **Counts:** attendance entries, advances total ₹, payments total ₹ (all time). **v1 doesn't show individual attendance or money entries.** That's the contractor's private book.
- **History:** this contractor's entries from the audit log.

### 6.4 Worker lookup (`/workers?mobile=`)
The support tool for "another contractor already has this number". Input: a 10‑digit mobile.
`GET /admin/workers?mobile=9812345601` returns:
- the **app account** with that mobile, if any (name, roles, email, link count);
- **every worker row** with that mobile across all contractors: contractor name + mobile, worker name as saved by that contractor, `active`, `linkStatus`, `leftBy`/`leftAt`, joined, last attendance date.

The active row (at most one) is highlighted, with a **Release worker** button:
- Dialog: required reason (shown in the audit log; not sent to anyone). Explain: "The worker becomes inactive with {contractor}. Their history stays. Any contractor (including {contractor}) can then add this number."
- Calls `POST /admin/workers/release { mobile, reason }`.
- Typical cases: the contractor is unreachable or refuses to free a worker who changed jobs; a suspended contractor still holds workers; a wrong number was entered.

### 6.5 Accounts search (`/accounts?q=`)
`GET /admin/accounts?q=&role=&page=`. Search by name, mobile or email. Columns: name, mobile, email, roles, contractor status (if any), created. Row → Account detail.

### 6.6 Account detail (`/accounts/:id`)
`GET /admin/accounts/{id}`. Shows the Account fields (§4.1), sessions count, last login, and:
- If the account is a contractor → link to its Contractor detail.
- **Worker links:** every contractor row linked to this account: contractor name, linkStatus, active, leftBy/leftAt, first/last attendance date.
- **Pending link requests** made by this account.
- Actions (admin only): **Force logout**, **Delete account** (§6.7).

**Never show passwords, password hashes, OTPs, tokens or access codes.** Admins can't set a user's password. Users reset it themselves (email OTP, or an app access code from their contractor for workers without email).

### 6.7 Delete account (admin, on a user's request)
Same effect as the user deleting it in the app (`POST /me/delete`, API §3.5). It happens **immediately and can't be undone**:
- **Worker account:** the account is removed. Contractors keep their worker rows and records, which become `unclaimed`.
- **Contractor account:** the account **and the whole book** (sites, workers, attendance, advances, payments) are removed. Their workers' numbers are freed.

The dialog must show what will be removed, with counts (e.g. "1 site, 8 workers, 412 attendance entries, ₹1,24,000 in payments"). It also requires a reason and typing the account's mobile number to confirm. Calls `POST /admin/accounts/{id}/delete`.

### 6.8 Audit log (`/audit`, admin only)
`GET /admin/audit?adminId=&action=&targetId=&page=`. Columns: time, admin, action, target (link), reason. Read‑only. **Every admin action is recorded by the server** (the panel doesn't write it).

## 7. Common UI rules

- **Every destructive or state‑changing action has a confirm dialog** stating the effect in one sentence. Reject, suspend, release and delete need a reason.
- After an action, refresh the affected data (invalidate the related queries) and show a toast ("Approved Ramji Prajapat").
- **Errors:** show `error.message` from the API in a red banner. For `INVALID_STATE` say "This was already changed by someone else. Refreshing." and reload. For `401` → go to `/login`.
- **Double‑click safety:** disable the button while the call runs.
- Empty states: "No contractors waiting for approval 🎉".
- **Accessibility:** buttons and inputs have labels; the colour of a status chip is never the only signal (include the text).

## 8. Public page: delete your account (`/delete-account`)

**Google Play requires** a web page where users can delete their account without the app. Host it in this panel's web app as a **public route** with no admin login, linked from the Play Store listing. Use the same visual style, English + Hindi text, and mobile‑first layout.

1. "Delete your Hajri Book account / अपना हाज़िरी बुक खाता हटाएँ". Inputs: role (Contractor / Worker), mobile, password.
2. `POST /auth/login { role, mobile, password }` (app API, §9 of API.md) → session.
3. A confirmation screen with the same text as the app:
   - Worker: "Your app account will be deleted now. Your contractors keep their own attendance and payment records for you."
   - Contractor: "Your account and all your records (sites, workers, attendance, payments) will be deleted now. This can't be undone."
4. Re‑enter the password → `POST /me/delete { password }` with `Authorization: Bearer <accessToken>`.
5. Done: "Your account has been deleted." Don't keep the token anywhere.

Errors: wrong password → "Wrong mobile or password"; too many tries → "Too many attempts. Try again in a few minutes"; a contractor still `pending_admin` can also delete (login returns a session). Also add a line: "Forgot your password? Reset it in the app first, or contact support@<domain>."

## 9. Admin API

### 9.0 Conventions (same as the app API)
Every response uses the envelope:
```json
{ "success": true, "data": { } }
{ "success": false, "error": { "code": "INVALID_STATE", "message": "Contractor is already active" } }
```
Auth: `Authorization: Bearer <adminAccessToken>` on everything except `/admin/auth/login` and `/admin/auth/refresh`.
Admin tokens are **separate** from app tokens. An app token on `/admin/*` → `401`. An admin token on app endpoints → `401`.

```ts
Paginated<T> { items: T[]; page: number; pageSize: number; total: number }   // page is 1-based
Admin { id: string; name: string; email: string; role: 'admin' | 'support' }
```

Shared errors: `UNAUTHORIZED` 401 (login again) · `ADMIN_FORBIDDEN` 403 (role too low) · `NOT_FOUND` 404 · `INVALID_STATE` 409 · `VALIDATION_FAILED` 400 (`fields`) · `RATE_LIMITED` 429.

### 9.1 Admin auth
| Method & path | Body | Response |
|---|---|---|
| `POST /admin/auth/login` | `{ email, password }` | `{ accessToken, refreshToken, expiresAt, admin: Admin }` |
| `POST /admin/auth/refresh` | `{ refreshToken }` | same as login |
| `POST /admin/auth/logout` | `{ refreshToken }` | `{}` |
| `GET /admin/auth/me` | — | `Admin` |

Access token 15 min; refresh 12 hours (shorter than the app's). Lock after 5 wrong passwords for 15 min (`TOO_MANY_ATTEMPTS` 429). Recommended: allow‑list of admin email domains; optional TOTP 2FA (v2).

### 9.2 Stats
`GET /admin/stats`
```json
{ "pendingContractors": 3, "activeContractors": 128, "workerAccounts": 940,
  "workerRows": 2210, "attendanceToday": 1532, "signupsLast7Days": 21 }
```

### 9.3 Contractors
`GET /admin/contractors?status=pending_admin&q=ramji&page=1&pageSize=20` → `Paginated<ContractorListItem>`
```json
{
  "items": [{
    "id": "0192…",                      // contractorId (not the account id)
    "account": { "id": "0192…", "name": "Ramji Prajapat", "mobile": "9876543210",
                 "email": "ramji@gmail.com", "emailVerified": true, "photoUrl": null,
                 "village": null, "city": "Jaipur", "district": "Jaipur", "state": "Rajasthan",
                 "pincode": "302001", "roles": ["contractor"],
                 "contractor": { "id": "0192…", "status": "pending_admin", "rejectReason": null } },
    "trade": "Civil contractor",
    "firstSiteName": "Shanti Nagar, Block B",
    "status": "pending_admin",
    "createdAt": 1761300000000,
    "approvedAt": null,
    "activeWorkers": 0,
    "lastSyncAt": null
  }],
  "page": 1, "pageSize": 20, "total": 3
}
```
`status` omitted = all. `q` matches name, mobile or email. Sort: pending → `createdAt` ascending; otherwise descending.

`GET /admin/contractors/{id}` →
```json
{
  "contractor": { "...": "ContractorListItem" },
  "sites": [{ "id": "…", "name": "Shanti Nagar, Block B", "workers": 5, "createdAt": 0 }],
  "workers": [{ "id": "…", "name": "Ramesh Yadav", "mobile": "9812345601", "skill": "mason",
                "wage": 800, "join": "2025-04-01", "active": true, "linkStatus": "active",
                "leftAt": null, "leftBy": null, "siteId": "…" }],
  "counts": { "attendance": 412, "advancesTotal": 18500, "paymentsTotal": 124000 },
  "sessions": 2,
  "lastLoginAt": 1761300000000
}
```

| Method & path | Body | Response | Allowed from | Side effects |
|---|---|---|---|---|
| `POST /admin/contractors/{id}/approve` | — | `{ id, status:'active', approvedAt }` | `pending_admin`, `rejected` | "Approved" email. The app moves on at the next "Check again" or app open |
| `POST /admin/contractors/{id}/reject` | `{ reason }` | `{ id, status:'rejected' }` | `pending_admin` | Email with reason. `rejectReason` = reason |
| `POST /admin/contractors/{id}/suspend` | `{ reason }` | `{ id, status:'suspended' }` | `active` | Revokes all sessions; email with reason. Sync calls get `403 CONTRACTOR_NOT_ACTIVE`, login gets `403 ACCOUNT_SUSPENDED` |
| `POST /admin/contractors/{id}/reactivate` | — | `{ id, status:'active' }` | `suspended` | Email. User logs in again |

Reason: 5–300 characters. Roles: **approve** and **reject**: `support` and `admin`. **Suspend** and **reactivate**: `admin` only (`ADMIN_FORBIDDEN` 403 for `support`).

### 9.4 Accounts
`GET /admin/accounts?q=&role=contractor|worker&page=&pageSize=` → `Paginated<{ account: Account, createdAt, lastLoginAt }>`

`GET /admin/accounts/{id}` →
```json
{
  "account": { "...": "Account" },
  "createdAt": 0, "lastLoginAt": 0, "sessions": 1,
  "workerLinks": [{ "workerId": "…", "contractorId": "…", "contractorName": "Ramji Prajapat",
                    "linkStatus": "active", "active": true, "leftAt": null, "leftBy": null,
                    "firstDate": "2025-04-01", "lastDate": "2026-10-24" }],
  "pendingRequests": [{ "id": "…", "contractorName": "Shree Constructions", "createdAt": 0 }]
}
```

| Method & path | Body | Response | Role |
|---|---|---|---|
| `POST /admin/accounts/{id}/logout` | `{ reason }` | `{ revoked: 2 }` | admin |
| `POST /admin/accounts/{id}/delete` | `{ reason, confirmMobile }` | `{ deleted: true }` | admin |

`delete` runs the same logic as the user's own `POST /me/delete` (API §3.5). `confirmMobile` must equal the account's mobile, otherwise `VALIDATION_FAILED`. To show counts in the dialog first, use the contractor detail counts.

### 9.5 Worker lookup and release
`GET /admin/workers?mobile=9812345601` →
```json
{
  "account": { "id": "…", "name": "Ramesh Yadav", "roles": ["worker"], "email": null } ,
  "rows": [
    { "workerId": "…", "contractorId": "…", "contractorName": "Ramji Prajapat", "contractorMobile": "9876543210",
      "name": "Ramesh Yadav", "skill": "mason", "active": true, "linkStatus": "active",
      "leftAt": null, "leftBy": null, "join": "2025-04-01", "lastAttendance": "2026-10-24" },
    { "workerId": "…", "contractorId": "…", "contractorName": "Mohan Builders", "contractorMobile": "9876500001",
      "name": "Ramesh", "skill": "mason", "active": false, "linkStatus": "active",
      "leftAt": "2025-09-30", "leftBy": "worker", "join": "2025-01-06", "lastAttendance": "2025-09-30" }
  ]
}
```
`account` is `null` when no one has signed up with that number. Deleted rows aren't returned.

`POST /admin/workers/release` `{ "mobile": "9812345601", "reason": "Worker moved to another contractor; Ramji unreachable" }`
→ `{ "workerId": "…", "contractorId": "…", "active": false, "leftAt": "2026-10-31", "leftBy": "admin" }`
Errors: `NOT_ACTIVE` 409 (no active row for this mobile). Roles: `support`, `admin`.

Effect: that worker row becomes `active=false`, `leftAt=today`, `leftBy='admin'`, with a new sync `rev`, so the contractor's phone gets it on its next sync. History stays. The number is now free. The original contractor **may** turn the worker back on later (unlike `leftBy='worker'`), subject to the one‑active‑contractor check.

### 9.6 Audit log
`GET /admin/audit?adminId=&action=&targetId=&page=&pageSize=` → `Paginated<AuditEntry>`
```json
{ "id": "…", "at": 1761300000000, "admin": { "id": "…", "name": "Priya", "role": "support" },
  "action": "contractor.reject", "targetType": "contractor", "targetId": "0192…",
  "targetLabel": "Ramji Prajapat (9876543210)", "reason": "Wrong business documents" }
```
Actions: `contractor.approve` · `contractor.reject` · `contractor.suspend` · `contractor.reactivate` · `account.logout` · `account.delete` · `worker.release` · `admin.login`.

## 10. Emails sent by the backend (for reference)
The panel doesn't send emails; the backend does it when an action succeeds. Write them in Hindi + English.

| Trigger | To | Content |
|---|---|---|
| Approve | contractor | "Your Hajri Book account is approved. Open the app to start." |
| Reject | contractor | Reason; "Reply to this email if you think this is a mistake." |
| Suspend | contractor | Reason; support contact |
| Reactivate | contractor | "Your account is active again. Log in to continue." |
| Delete (by admin) | account email, if any | "Your account was deleted on your request." |

## 11. Security and privacy

- HTTPS only. Store the admin access token **in memory**, and the refresh token in an **httpOnly, Secure, SameSite=Strict cookie** if the backend supports it; otherwise in `sessionStorage` (not `localStorage`).
- Log out after 30 minutes of inactivity.
- Don't show or export attendance and money entries (v1); totals only. No CSV export of personal data in v1.
- Every list is paginated (max `pageSize` 100). Don't load everything.
- The `/dev/*` endpoints (API §7.1) must not exist in production. The panel never calls them.

## 12. Acceptance checklist

- [ ] Admin logs in; wrong password 5× → locked message. A `support` admin doesn't see Suspend, Reactivate, Delete, Force logout, or the Audit log.
- [ ] Dashboard shows the pending count. Clicking it opens Contractors · Pending, oldest first.
- [ ] Approve a pending contractor → status `active`. In the app, "Check again" on the waiting screen opens Home.
- [ ] Reject with reason → a contractor still on the waiting screen sees the reason after "Check again"; a new login shows "not approved / suspended". Approve later → works.
- [ ] Suspend an active contractor → their phone is logged out on its next call; login is blocked. Reactivate → login works.
- [ ] Two admins approve the same contractor at once → the second sees "already changed" and the page refreshes.
- [ ] Worker lookup by mobile shows every contractor row; Release on the active row → the original contractor's app shows the worker inactive after sync; another contractor can now add the number.
- [ ] Account delete (admin) requires the typed mobile; a worker deletion leaves the contractors' rows as `unclaimed`; a contractor deletion removes the book and frees their workers' numbers.
- [ ] `/delete-account` works on a phone browser for both roles, with no admin login.
- [ ] Every action appears in the audit log with admin, time and reason.
- [ ] No password, OTP, token or access code is visible anywhere in the panel.

## 13. Related docs (background only)
- `docs/API.md`: the app API. §2 auth (login used by `/delete-account`), §3.5 account deletion, §7 summary of admin endpoints, §8 limits.
- `docs/APP_FLOW_AND_LOGIC.md`: app behaviour. §5.3 waiting for approval, §5.9 delete account, §10 one contractor at a time and "Working here".
- `docs/OPEN_QUESTIONS.md`: decided product rules (OQ‑7 admin panel, OQ‑17 one contractor, OQ‑20 worker leaves, OQ‑21 deletion).
