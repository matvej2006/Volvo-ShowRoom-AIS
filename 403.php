<?php
require_once __DIR__ . '/config/auth.php';
?>
<!DOCTYPE html>
<html lang="<?= current_lang() ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>403 — Доступ запрещён | VolvoCarsBy</title>
    <link rel="stylesheet" href="/Volvo_Showroom/assets/css/style.css">
    <link rel="stylesheet" href="/Volvo_Showroom/assets/css/403_404_style.css">
</head>

<body>
    <header class="error-logo" id="header">
        <div class="container">
            <nav class="nav">
                <a href="/Volvo_Showroom/index.php"><img src="/Volvo_Showroom/assets/images/volvo_new_logo-freelogovectors.net_.png" alt="" class="nav-logo"></a>
            </nav>
        </div>
    </header>
    <div class="error-page">
        <div class="error-glass">
            <div class="error-code">403</div>
            <div class="error-icon">
                <svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <rect x="3" y="11" width="18" height="11" rx="2" ry="2" />
                    <path d="M7 11V7a5 5 0 0 1 10 0v4" />
                </svg>
            </div>
            <h1 class="error-title">Доступ <strong>запрещён</strong></h1>
            <p class="error-text">У вас нет прав для доступа к этой странице. Если вы считаете, что это ошибка, свяжитесь с администратором.</p>
            <div class="error-actions">
                <button onclick="location.href='/Volvo_Showroom/index.php'" class="btn btn-primary">На главную</button>
                <button onclick="history.back()" class="btn btn-outline">Назад</button>
            </div>
        </div>
    </div>

</body>

</html>