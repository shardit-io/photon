<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Auth Login</title>
    <style>
        body { font-family: sans-serif; background: #f5f7fb; color: #111827; margin: 0; }
        .wrap { max-width: 420px; margin: 48px auto; background: #fff; border: 1px solid #dbe2ea; border-radius: 16px; padding: 24px; box-shadow: 0 20px 50px rgba(15, 23, 42, .08); }
        h1 { margin: 0 0 8px; font-size: 28px; }
        p { color: #4b5563; }
        label { display: block; margin: 16px 0 8px; font-size: 14px; font-weight: 600; }
        input { width: 100%; box-sizing: border-box; padding: 12px 14px; border-radius: 10px; border: 1px solid #cbd5e1; }
        button, a.btn { width: 100%; box-sizing: border-box; margin-top: 14px; padding: 12px 14px; border-radius: 10px; border: 0; background: #111827; color: #fff; font-weight: 600; cursor: pointer; text-decoration: none; display: inline-block; text-align: center; }
        .secondary { background: #fff; color: #111827; border: 1px solid #cbd5e1; }
        .meta { margin-top: 16px; font-size: 14px; }
        .status { margin-top: 16px; padding: 12px 14px; border-radius: 10px; background: #eef2ff; color: #312e81; white-space: pre-wrap; }
    </style>
</head>
<body>
<div class="wrap">
    <h1>Login</h1>
    <p>Dev-only page for quick manual auth checks.</p>

    <form id="login-form">
        <label for="email">Email</label>
        <input id="email" name="email" type="email" value="alice@example.com" required>

        <label for="password">Password</label>
        <input id="password" name="password" type="password" value="password123" required>

        <button type="submit">Login with Credentials</button>
    </form>

    <button id="google-login" class="secondary" type="button">Login with Google</button>
    <a class="btn secondary" href="{{ url('/auth/v1/register') }}">Open Register Page</a>
    <a class="btn secondary" href="{{ url('/auth/v1/dashboard') }}">Open Dashboard</a>

    <div id="status" class="status" hidden></div>
</div>

<script>
const apiBase = '/api/auth/v1';
const dashboardUrl = '{{ url('/auth/v1/dashboard') }}';
const statusBox = document.getElementById('status');

function setStatus(message) {
    statusBox.hidden = false;
    statusBox.textContent = message;
}

document.getElementById('login-form').addEventListener('submit', async (event) => {
    event.preventDefault();

    const formData = new FormData(event.currentTarget);
    const payload = Object.fromEntries(formData.entries());

    const response = await fetch(`${apiBase}/login`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify(payload),
    });

    const json = await response.json();

    if (!response.ok) {
        setStatus(JSON.stringify(json, null, 2));
        return;
    }

    localStorage.setItem('auth_token', json.token);
    window.location.href = dashboardUrl;
});

document.getElementById('google-login').addEventListener('click', () => {
    const redirectUrl = encodeURIComponent(dashboardUrl);
    window.location.href = `${apiBase}/google/redirect?redirect_url=${redirectUrl}`;
});
</script>
</body>
</html>
