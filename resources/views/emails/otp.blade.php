@php($hi = $lang === 'hi')
<!DOCTYPE html>
<html lang="{{ $lang }}">
<body style="margin:0;padding:24px;background:#f8fafc;font-family:'Noto Sans Devanagari','Segoe UI',Arial,sans-serif;color:#0f172a;">
    <div style="max-width:520px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;padding:24px;">
        <p style="margin:0 0 16px;font-size:18px;font-weight:600;">{{ $hi ? 'हाज़िरी बुक' : 'Hajri Book' }}</p>

        <p style="margin:0 0 12px;">
            @switch($purpose)
                @case('signup') {{ $hi ? 'अपना ईमेल पक्का करने के लिए यह कोड ऐप में डालें:' : 'Enter this code in the app to verify your email:' }} @break
                @case('reset') {{ $hi ? 'पासवर्ड बदलने के लिए यह कोड ऐप में डालें:' : 'Enter this code in the app to reset your password:' }} @break
                @case('email_change') {{ $hi ? 'नया ईमेल पक्का करने के लिए यह कोड ऐप में डालें:' : 'Enter this code in the app to confirm your new email:' }} @break
                @case('invite') {{ $hi ? 'आपके ठेकेदार ने आपको जोड़ा है। जुड़ने के लिए यह कोड उन्हें बताएँ:' : 'Your contractor is adding you. Tell them this code to link your account:' }} @break
                @default {{ $hi ? 'आपका कोड:' : 'Your code:' }}
            @endswitch
        </p>

        <p style="margin:0 0 16px;font-size:32px;font-weight:700;letter-spacing:8px;font-family:Consolas,monospace;">{{ $code }}</p>

        <p style="margin:0;color:#475569;font-size:14px;">
            {{ $hi ? "यह कोड {$minutes} मिनट तक चलेगा। इसे किसी को न बताएँ।" : "The code works for {$minutes} minutes. Don't share it with anyone." }}
            @if ($purpose === 'invite')
                {{ $hi ? '(सिर्फ़ अपने ठेकेदार को)' : '(only with your contractor)' }}
            @endif
        </p>

        <p style="margin:16px 0 0;color:#475569;font-size:14px;">
            {{ $hi ? 'अगर आपने यह नहीं माँगा था, तो इस ईमेल को अनदेखा करें।' : "If you didn't ask for this, ignore this email." }}
        </p>

        <p style="margin:24px 0 0;font-size:12px;color:#64748b;">— Hajri Book · {{ $supportEmail }}</p>
    </div>
</body>
</html>
