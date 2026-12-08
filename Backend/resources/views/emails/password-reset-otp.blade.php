<!doctype html>
<html lang="en">
<body>
    <h1>EMS Password Reset Code</h1>
    <p>Dear {{ $fullName }},</p>
    <p>Use the single-use verification code below to reset your Education Management System (EMS) password:</p>
    <p style="font-family: monospace; font-size: 28px; font-weight: 700; letter-spacing: 6px; margin: 18px 0;">
        {{ $otpCode }}
    </p>
    <p>This code expires in {{ $expiresInMinutes }} minutes and can only be used once. Requesting a new code invalidates any earlier code.</p>
    <p>If you did not request a password reset, you can safely ignore this email. Your password will not change unless this code is entered.</p>
    <p>Best regards,<br><strong>EMS Security Team</strong></p>
</body>
</html>
