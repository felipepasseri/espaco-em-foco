<?php
require_once __DIR__ . '/caminhos.php';
session_start();

$_SESSION = [];

session_destroy();

header("Location: " . URL_BASE . "/index.php");
exit();
