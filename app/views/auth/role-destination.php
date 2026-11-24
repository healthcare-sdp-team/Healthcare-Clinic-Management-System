<?php

require_once __DIR__ . '/shell.php';

requireAccount($role);
$passwordChanged = $_SESSION['password_change_notice'] ?? false;
unset($_SESSION['password_change_notice']);
ob_start();
?>
<?php if ($passwordChanged): ?><p role="status">Your password has been updated successfully.</p><?php endif; ?>
<p>You are signed in. This development page confirms access for your role.</p>
<?php authLogoutForm(); ?>
<?php authPage(ucfirst($role) . ' access', ob_get_clean()); ?>

