<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Password reset code</title>
</head>
<body>
    <main>
        <h1>Reset your SMS Ark password</h1>
        <p>Use the following verification code to continue resetting your password:</p>
        <p style="font-size: 2rem; font-weight: bold; letter-spacing: 0.5rem;">
            {{ $otp }}
        </p>
        <p>This code expires in five minutes. Do not share it with anyone.</p>
        <p>If you did not request a password reset, you can ignore this email.</p>
    </main>
</body>
</html>
