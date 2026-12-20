@php $rtl = $lang === 'ar'; @endphp
<!DOCTYPE html>
<html lang="{{ $lang }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $subjectLine }}</title></head>
<body style="margin:0;padding:24px;background:#f2f5f8;font-family:{{ $rtl ? 'Tahoma,Arial' : 'Segoe UI,Arial' }},sans-serif;color:#0e2431;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:14px;border:1px solid #e3eaef;overflow:hidden;">
    <tr><td style="background:#075475;padding:18px 24px;color:#ffffff;font-weight:700;font-size:18px;">WAFA</td></tr>
    <tr><td style="padding:24px;text-align:{{ $rtl ? 'right' : 'left' }};">
        <p style="margin:0 0 12px;font-size:16px;font-weight:700;">{{ $subjectLine }}</p>
        <p style="margin:0 0 18px;font-size:15px;line-height:1.6;">{{ $line }}</p>
        @if ($reference)<p style="margin:0 0 18px;font-size:14px;color:#607380;">{{ $rtl ? 'رقم الطلب' : 'Reference' }}: <strong style="color:#0e2431;">{{ $reference }}</strong></p>@endif
        @if ($url)
            <p style="margin:0 0 18px;"><a href="{{ $url }}" style="display:inline-block;background:#0A7A84;color:#ffffff;text-decoration:none;padding:11px 20px;border-radius:999px;font-weight:600;">{{ $staff ? 'Open in WAFA Admin' : ($rtl ? 'تسجيل الدخول للاطلاع' : 'Sign in to view') }}</a></p>
        @endif
        <p style="margin:0;font-size:12px;color:#607380;line-height:1.5;">{{ $rtl ? 'لحماية البيانات لا تتضمن هذه الرسالة أي معلومات شخصية أو طبية أو مستندات. يرجى تسجيل الدخول إلى البوابة للاطلاع على التفاصيل.' : 'For your privacy this message contains no personal, medical or document details. Please sign in to the portal to view them.' }}</p>
    </td></tr>
</table>
</body>
</html>
