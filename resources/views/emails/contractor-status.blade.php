<!DOCTYPE html>
<html lang="hi">
<body style="margin:0;padding:24px;background:#f8fafc;font-family:'Noto Sans Devanagari','Segoe UI',Arial,sans-serif;color:#0f172a;">
    <div style="max-width:520px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;padding:24px;">
        <p style="margin:0 0 16px;font-size:18px;font-weight:600;">हाज़िरी बुक / Hajri Book</p>

        <p style="margin:0 0 16px;">नमस्ते {{ $name }} / Hello {{ $name }},</p>

        @switch($action)
            @case('approve')
                <p>आपका हाज़िरी बुक खाता स्वीकृत हो गया है। शुरू करने के लिए ऐप खोलें।</p>
                <p>Your Hajri Book account is approved. Open the app to start.</p>
                @break

            @case('reject')
                <p>आपका हाज़िरी बुक खाता स्वीकृत नहीं हुआ। कारण:</p>
                <p>Your Hajri Book signup was not approved. Reason:</p>
                <p style="padding:12px;background:#fef2f2;border-radius:8px;">{{ $reason }}</p>
                <p>अगर आपको लगता है कि यह गलती है, तो इस ईमेल का जवाब दें।<br>Reply to this email if you think this is a mistake.</p>
                @break

            @case('suspend')
                <p>आपका हाज़िरी बुक खाता निलंबित कर दिया गया है। कारण:</p>
                <p>Your Hajri Book account has been suspended. Reason:</p>
                <p style="padding:12px;background:#fef2f2;border-radius:8px;">{{ $reason }}</p>
                <p>सहायता के लिए संपर्क करें / For help, contact: <a href="mailto:{{ $supportEmail }}">{{ $supportEmail }}</a></p>
                @break

            @case('reactivate')
                <p>आपका खाता फिर से चालू है। जारी रखने के लिए लॉग इन करें।</p>
                <p>Your account is active again. Log in to continue.</p>
                @break
        @endswitch

        <p style="margin:24px 0 0;font-size:12px;color:#64748b;">— Hajri Book team · {{ $supportEmail }}</p>
    </div>
</body>
</html>
