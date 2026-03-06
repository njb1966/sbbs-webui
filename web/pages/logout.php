<?php
removeWebSession();
$_SESSION = [];
session_destroy();
header('Location: /');
exit;
