<!doctype html>
<html lang="en">
<body>
    <h1>Welcome to EMS</h1>
    <p>Dear {{ $fullName }},</p>
    <p>Welcome to the Education Management System (EMS). Your {{ $roleName }} account has been created and is ready for use.</p>
    <p>Please use the following credentials to sign in:</p>
    <ul>
        <li><strong>Login Email:</strong> {{ $emailAddress }}</li>
        <li><strong>Initial Password:</strong> {{ $temporaryPassword }}</li>
    </ul>
    <p>For your security, please sign in and change your password at your earliest convenience. EMS will require you to choose a new password before using the system.</p>
    <p>If you did not expect this account, contact your school administrator.</p>
    <p>Best regards,<br><strong>EMS Administration Team</strong></p>
</body>
</html>
