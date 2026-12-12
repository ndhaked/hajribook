<!DOCTYPE html>
<html lang="hi">
<body style="margin:0;padding:24px;background:#f8fafc;font-family:'Noto Sans Devanagari','Segoe UI',Arial,sans-serif;color:#0f172a;">
    <div style="max-width:520px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;padding:24px;">
        <p style="margin:0 0 16px;font-size:18px;font-weight:600;">हाज़िरी बुक / Hajri Book</p>

        <p style="margin:0 0 16px;">नमस्ते {{ $name }} / Hello {{ $name }},</p>

        <p>आपके अनुरोध पर आपका हाज़िरी बुक खाता हटा दिया गया है।</p>
        <p>Your Hajri Book account was deleted on your request.</p>

        <p>अगर आपने यह अनुरोध नहीं किया था, तो तुरंत संपर्क करें / If you didn't ask for this, contact us right away: <a href="mailto:{{ $supportEmail }}">{{ $supportEmail }}</a></p>

        <p style="margin:24px 0 0;font-size:12px;color:#64748b;">— Hajri Book team · {{ $supportEmail }}</p>
    </div>
</body>
</html>
