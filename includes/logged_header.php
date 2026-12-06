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
                <?php if (is_admin()): ?>
                    <button type="button" onclick="location.href='admin/index.php'" class="btn btn-outline" style="padding: 10px 20px; font-size: 12px;">Панель администратора</button>
                <?php elseif (is_manager()): ?>
                    <button type="button" onclick="location.href='manager/index.php'" class="btn btn-outline" style="padding: 10px 20px; font-size: 12px;">Панель менеджера</button>
                <?php endif; ?>
                <?php $favCount = favorite_count((int) current_user()['id']); ?>
                <button type="button" onclick="location.href='favorites.php'" class="btn btn-outline" style="padding: 10px 20px; font-size: 12px;">
                    Избранное<?= $favCount > 0 ? ' (' . (int) $favCount . ')' : '' ?>
                </button>
                <button type="button" onclick="location.href='profile.php'" class="btn btn-outline" style="padding: 10px 20px; font-size: 12px;">Личный кабинет</button>
                <button type="button" onclick="location.href='logout.php'" class="btn btn-outline" style="padding: 10px 20px; font-size: 12px;">Выйти</button>
            </div>
            <button class="mobile-toggle" id="mobileToggle" aria-label="Меню">
                <span></span>
                <span></span>
                <span></span>
            </button>
        </nav>
    </div>
</header>