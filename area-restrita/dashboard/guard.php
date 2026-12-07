<?php
// IBR Hospital — porteiro do painel: nenhuma tela é enviada sem login.
// No Apache, o .htaccess desta pasta faz todo *.html passar por aqui.
require_once __DIR__ . '/../../api/config.php';
startSession();
header('Cache-Control: no-store, no-cache, must-revalidate');
if (!isLoggedIn()) { header('Location: ../login.html', true, 302); exit; }

$p = basename($_GET['p'] ?? 'index.html');
if (!preg_match('/^[a-z0-9_-]+\.html$/i', $p) || !is_file(__DIR__ . '/' . $p)) { http_response_code(404); exit('Página não encontrada'); }
header('Content-Type: text/html; charset=utf-8');
readfile(__DIR__ . '/' . $p);
