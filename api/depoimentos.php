<?php
// IBR Hospital — api/depoimentos.php  (IBR Experience › Sua voz transforma)
// Prints de avaliações (Google etc.) enviados pela área restrita.
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

try {
    require_once 'config.php';
    $pdo = getDB();
    $pdo->exec("CREATE TABLE IF NOT EXISTS `depoimentos` (
        `id`         INT          NOT NULL AUTO_INCREMENT,
        `imagem`     VARCHAR(500) NOT NULL,
        `legenda`    VARCHAR(200) NOT NULL DEFAULT '',
        `ordem`      INT          NOT NULL DEFAULT 1,
        `status`     ENUM('ativo','inativo') NOT NULL DEFAULT 'ativo',
        `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS `depoimentos_textos` (`chave` VARCHAR(40) NOT NULL, `valor` TEXT NOT NULL, PRIMARY KEY (`chave`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (Throwable $e) {
    error_log('[IBR] ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Erro de conexão com o banco.']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$input  = json_decode(file_get_contents('php://input'), true) ?? [];

if ($method !== 'GET') {
    startSession();
    if (!isLoggedIn()) { http_response_code(401); echo json_encode(['success' => false, 'message' => 'Não autorizado.']); exit; }
    requirePermission('depoimentos');
}

// Salva o print enviado (JPG, PNG ou WEBP, até 5MB) conferindo o conteúdo real do arquivo.
function salvarPrint(string $campo): ?string {
    if (empty($_FILES[$campo]['name'])) return null;
    $f = $_FILES[$campo];
    if ($f['error'] !== UPLOAD_ERR_OK) json(false, [], 'Erro ao enviar a imagem (máx 5MB).');
    if ($f['size'] > 5 * 1024 * 1024) json(false, [], 'Imagem muito grande (máx 5MB).');
    $ini = file_get_contents($f['tmp_name'], false, null, 0, 12);
    if (str_starts_with($ini, "\xFF\xD8\xFF")) $ext = 'jpg';
    elseif (str_starts_with($ini, "\x89PNG")) $ext = 'png';
    elseif (substr($ini, 0, 4) === 'RIFF' && substr($ini, 8, 4) === 'WEBP') $ext = 'webp';
    else json(false, [], 'Formato inválido. Envie a imagem em JPG, PNG ou WEBP.');
    $dir = __DIR__ . '/../uploads/depoimentos/';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $nome = 'dep_' . bin2hex(random_bytes(8)) . '.' . $ext;
    move_uploaded_file($f['tmp_name'], $dir . $nome);
    return '/uploads/depoimentos/' . $nome;
}
function apagarPrint(string $url): void {
    if (strpos($url, '/uploads/depoimentos/') !== 0) return;
    $p = __DIR__ . '/..' . $url;
    if (is_file($p)) @unlink($p);
}

// ── GET textos da página ──
if ($method === 'GET' && isset($_GET['textos'])) {
    try {
        $t = $pdo->query("SELECT chave, valor FROM depoimentos_textos")->fetchAll(PDO::FETCH_KEY_PAIR);
        echo json_encode(['success' => true, 'textos' => $t ?: new stdClass()]);
    } catch (Throwable $e) { error_log('[IBR] ' . $e->getMessage()); echo json_encode(['success' => false, 'message' => 'Erro ao buscar.']); }
    exit;
}

// ── GET lista ──
if ($method === 'GET') {
    try {
        startSession();
        $tudo = isLoggedIn() && (($_SESSION['usuario_nivel'] ?? '') === 'admin' || in_array('depoimentos', $_SESSION['usuario_permissoes'] ?? [], true));
        $sql = $tudo ? "SELECT * FROM depoimentos ORDER BY ordem ASC, id DESC"
                     : "SELECT id, imagem, legenda FROM depoimentos WHERE status='ativo' ORDER BY ordem ASC, id DESC";
        echo json_encode(['success' => true, 'data' => $pdo->query($sql)->fetchAll()]);
    } catch (Throwable $e) { error_log('[IBR] ' . $e->getMessage()); echo json_encode(['success' => false, 'message' => 'Erro ao buscar.']); }
    exit;
}

// ── POST textos ──
if ($method === 'POST' && ($_POST['acao'] ?? '') === 'textos') {
    try {
        $st = $pdo->prepare("INSERT INTO depoimentos_textos (chave, valor) VALUES (?,?) ON DUPLICATE KEY UPDATE valor=VALUES(valor)");
        foreach (['subtitulo' => 400, 'intro' => 600] as $k => $max) {
            $v = trim($_POST[$k] ?? '');
            if (mb_strlen($v) > $max) { echo json_encode(['success' => false, 'message' => 'Texto muito longo (máx ' . $max . ' caracteres).']); exit; }
            $st->execute([$k, $v]);
        }
        echo json_encode(['success' => true]);
    } catch (Throwable $e) { error_log('[IBR] ' . $e->getMessage()); echo json_encode(['success' => false, 'message' => 'Erro ao salvar.']); }
    exit;
}

// ── POST cria / edita ──
if ($method === 'POST') {
    try {
        $id      = intval($_POST['id'] ?? 0);
        $legenda = trim($_POST['legenda'] ?? '');
        $ordem   = intval($_POST['ordem'] ?? 1);
        $status  = in_array($_POST['status'] ?? '', ['ativo', 'inativo'], true) ? $_POST['status'] : 'ativo';
        if (mb_strlen($legenda) > 200) { echo json_encode(['success' => false, 'message' => 'Legenda muito longa (máx 200 caracteres).']); exit; }

        $nova = salvarPrint('imagem');
        if ($id) {
            $s = $pdo->prepare("SELECT imagem FROM depoimentos WHERE id=?"); $s->execute([$id]);
            $velha = $s->fetchColumn();
            if ($velha === false) { echo json_encode(['success' => false, 'message' => 'Depoimento não encontrado.']); exit; }
            $pdo->prepare("UPDATE depoimentos SET imagem=?, legenda=?, ordem=?, status=? WHERE id=?")->execute([$nova ?? $velha, $legenda, $ordem, $status, $id]);
            if ($nova) apagarPrint($velha);
            echo json_encode(['success' => true]);
        } else {
            if (!$nova) { echo json_encode(['success' => false, 'message' => 'Envie a imagem do depoimento.']); exit; }
            $pdo->prepare("INSERT INTO depoimentos (imagem, legenda, ordem, status) VALUES (?,?,?,?)")->execute([$nova, $legenda, $ordem, $status]);
            echo json_encode(['success' => true, 'id' => $pdo->lastInsertId()]);
        }
    } catch (Throwable $e) { error_log('[IBR] ' . $e->getMessage()); echo json_encode(['success' => false, 'message' => 'Erro ao salvar.']); }
    exit;
}

// ── DELETE ──
if ($method === 'DELETE') {
    try {
        $id = intval($input['id'] ?? 0);
        if (!$id) { echo json_encode(['success' => false, 'message' => 'ID inválido.']); exit; }
        $s = $pdo->prepare("SELECT imagem FROM depoimentos WHERE id=?"); $s->execute([$id]);
        $img = $s->fetchColumn();
        $pdo->prepare("DELETE FROM depoimentos WHERE id=?")->execute([$id]);
        if ($img) apagarPrint($img);
        echo json_encode(['success' => true]);
    } catch (Throwable $e) { error_log('[IBR] ' . $e->getMessage()); echo json_encode(['success' => false, 'message' => 'Erro ao excluir.']); }
    exit;
}

http_response_code(405);
echo json_encode(['success' => false, 'message' => 'Método não permitido.']);
