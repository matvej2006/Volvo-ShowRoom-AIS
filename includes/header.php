<header class="header" id="header">
    <div class="container-header">
        <nav class="nav">
            <a href="/Volvo_Showroom/index.php"><img src="assets/images/volvo_new_logo-freelogovectors.net_.png" alt="" class="nav-logo"></a>
            <ul class="nav-menu" id="navMenu">
                <li><a href="catalog.php">Модели</a></li>
                <li><a href="index.php#electric">Электрификация</a></li>
                <li><a href="index.php#safety">Безопасность</a></li>
                <li><a href="index.php#services">Сервис</a></li>
                <li><a href="test-drive.php">Тест-драйв</a></li>
                <li><a href="contacts.php">Контакты</a></li>
                <li class="nav-lang-item"><?= lang_switch_html() ?></li>
            </ul>
            <div class="nav-actions">
                <?= lang_switch_html() ?>
                <button onclick="location.href='login.php'" class="btn btn-outline" style="padding: 10px 24px; font-size: 12px;">Войти</button>
                <button onclick="location.href='register.php'" class="btn btn-primary" style="padding: 10px 24px; font-size: 12px;">Зарегистрироваться</button>
            </div>
            <button class="mobile-toggle" id="mobileToggle" aria-label="Меню">
                <span></span>
                <span></span>
                <span></span>
            </button>
        </nav>
    </div>
</header>