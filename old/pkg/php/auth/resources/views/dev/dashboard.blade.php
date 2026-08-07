<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Auth Dashboard</title>
    <style>
        body { font-family: sans-serif; background: #f5f7fb; color: #111827; margin: 0; }
        .wrap { max-width: 720px; margin: 48px auto; background: #fff; border: 1px solid #dbe2ea; border-radius: 16px; padding: 24px; box-shadow: 0 20px 50px rgba(15, 23, 42, .08); }
        h1 { margin: 0 0 8px; font-size: 28px; }
        p { color: #4b5563; }
        .actions { display: flex; gap: 12px; flex-wrap: wrap; margin-top: 20px; }
        button, a.btn { box-sizing: border-box; padding: 12px 14px; border-radius: 10px; border: 0; background: #111827; color: #fff; font-weight: 600; cursor: pointer; text-decoration: none; display: inline-block; text-align: center; }
        .secondary { background: #fff; color: #111827; border: 1px solid #cbd5e1; }
        .status { margin-top: 16px; padding: 12px 14px; border-radius: 10px; background: #eef2ff; color: #312e81; white-space: pre-wrap; }
    </style>
</head>
<body>
<div class="wrap">
    <h1>Dashboard</h1>
    <p>Reads Sanctum token from query string or localStorage and checks `/me`.</p>

    <div class="actions">
        <button id="me-button" type="button">Load Me</button>
        <button id="logout-button" type="button">Logout</button>
        <a class="btn secondary" href="{{ url('/auth/v1/login') }}">Login</a>
        <a class="btn secondary" href="{{ url('/auth/v1/register') }}">Register</a>
    </div>

    <div id="status" class="status"></div>
</div>

<script>
const apiBase = '/api/auth/v1';
const statusBox = document.getElementById('status');
const url = new URL(window.location.href);
const tokenFromQuery = url.searchParams.get('token');
const errorFromQuery = url.searchParams.get('error');

if (tokenFromQuery) {
    localStorage.setItem('auth_token', tokenFromQuery);
    url.searchParams.delete('token');
    history.replaceState({}, '', url.toString());
}

if (errorFromQuery) {
    statusBox.textContent = `Google auth error: ${errorFromQuery}`;
    url.searchParams.delete('error');
    history.replaceState({}, '', url.toString());
} else {
    statusBox.textContent = 'No request yet.';
}

function authHeaders() {
    const token = localStorage.getItem('auth_token');
    return token ? { 'Authorization': `Bearer ${token}`, 'Accept': 'application/json' } : { 'Accept': 'application/json' };
}

document.getElementById('me-button').addEventListener('click', async () => {
    const response = await fetch(`${apiBase}/me`, {
        headers: authHeaders(),
    });

    const json = await response.json();
    statusBox.textContent = JSON.stringify(json, null, 2);
});

document.getElementById('logout-button').addEventListener('click', async () => {
    const response = await fetch(`${apiBase}/logout`, {
        method: 'POST',
        headers: {
            ...authHeaders(),
            'Content-Type': 'application/json',
        },
        body: JSON.stringify({}),
    });

    const json = await response.json();
    localStorage.removeItem('auth_token');
    statusBox.textContent = JSON.stringify(json, null, 2);
});
</script>
</body>
</html>
