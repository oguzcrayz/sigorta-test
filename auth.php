<?php
require_once __DIR__ . '/includes/config.php';
setSecurityHeaders();

// Already logged in? Redirect to main page
if (!empty($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Giriş Yap - Sigorta Hakemliği Sınavı</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="auth-page">
    <div class="auth-container">
        <div class="auth-card">
            <div class="auth-header">
                <h1>Sigorta Hakemliği Sınavı</h1>
                <p>Hibrit Çalışma Sistemi</p>
            </div>

            <div class="auth-tabs">
                <button class="auth-tab active" onclick="showTab('login')">Giriş Yap</button>
                <button class="auth-tab" onclick="showTab('register')">Kayıt Ol</button>
            </div>

            <div id="auth-message" class="auth-message" style="display:none;"></div>

            <!-- Login Form -->
            <form id="login-form" class="auth-form" onsubmit="handleLogin(event)">
                <div class="form-group">
                    <label for="login-email">E-posta</label>
                    <input type="email" id="login-email" required placeholder="ornek@email.com">
                </div>
                <div class="form-group">
                    <label for="login-password">Şifre</label>
                    <input type="password" id="login-password" required placeholder="Şifreniz" minlength="6">
                </div>
                <button type="submit" class="btn btn-primary btn-full" id="login-btn">Giriş Yap</button>
                <p class="auth-hint">Demo: demo@test.com / 123456</p>
            </form>

            <!-- Register Form -->
            <form id="register-form" class="auth-form" style="display:none;" onsubmit="handleRegister(event)">
                <div class="form-group">
                    <label for="reg-name">Ad Soyad</label>
                    <input type="text" id="reg-name" required placeholder="Adınız Soyadınız">
                </div>
                <div class="form-group">
                    <label for="reg-email">E-posta</label>
                    <input type="email" id="reg-email" required placeholder="ornek@email.com">
                </div>
                <div class="form-group">
                    <label for="reg-password">Şifre</label>
                    <input type="password" id="reg-password" required placeholder="En az 6 karakter" minlength="6">
                </div>
                <button type="submit" class="btn btn-primary btn-full" id="reg-btn">Kayıt Ol</button>
            </form>
        </div>
    </div>

    <script>
    function showTab(tab) {
        document.querySelectorAll('.auth-tab').forEach(t => t.classList.remove('active'));
        document.getElementById('login-form').style.display = tab === 'login' ? 'block' : 'none';
        document.getElementById('register-form').style.display = tab === 'register' ? 'block' : 'none';
        document.querySelector(`.auth-tab:${tab === 'login' ? 'first' : 'last'}-child`).classList.add('active');
        hideMessage();
    }

    function showMessage(text, type) {
        const el = document.getElementById('auth-message');
        el.textContent = text;
        el.className = 'auth-message ' + type;
        el.style.display = 'block';
    }

    function hideMessage() {
        document.getElementById('auth-message').style.display = 'none';
    }

    async function handleLogin(e) {
        e.preventDefault();
        const btn = document.getElementById('login-btn');
        btn.disabled = true;
        btn.textContent = 'Giriş yapılıyor...';

        try {
            const res = await fetch('api/auth.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'login',
                    email: document.getElementById('login-email').value,
                    password: document.getElementById('login-password').value
                })
            });
            const data = await res.json();

            if (data.success) {
                window.location.href = 'index.php';
            } else {
                showMessage(data.error || 'Giriş başarısız', 'error');
            }
        } catch (err) {
            showMessage('Bağlantı hatası', 'error');
        } finally {
            btn.disabled = false;
            btn.textContent = 'Giriş Yap';
        }
    }

    async function handleRegister(e) {
        e.preventDefault();
        const btn = document.getElementById('reg-btn');
        btn.disabled = true;
        btn.textContent = 'Kayıt yapılıyor...';

        try {
            const res = await fetch('api/auth.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'register',
                    name: document.getElementById('reg-name').value,
                    email: document.getElementById('reg-email').value,
                    password: document.getElementById('reg-password').value
                })
            });
            const data = await res.json();

            if (data.success) {
                window.location.href = 'index.php';
            } else {
                showMessage(data.error || 'Kayıt başarısız', 'error');
            }
        } catch (err) {
            showMessage('Bağlantı hatası', 'error');
        } finally {
            btn.disabled = false;
            btn.textContent = 'Kayıt Ol';
        }
    }
    </script>
</body>
</html>
