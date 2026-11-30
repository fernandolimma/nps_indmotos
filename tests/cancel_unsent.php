<?php

require __DIR__ . '/../vendor/autoload.php';

use App\Core\Database;
use App\Models\ClienteOS;

if (!str_starts_with((string) getenv('DB_NAME'), 'nps_cancel_test_')) {
    throw new RuntimeException('Este teste exige um banco isolado nps_cancel_test_.');
}

$db = Database::getInstance();
$db->query("CREATE TABLE clientes_os (
    id INT AUTO_INCREMENT PRIMARY KEY,
    status_email ENUM('nao_enviado', 'enviado', 'retornado_erro') NOT NULL DEFAULT 'nao_enviado',
    status_whatsapp ENUM('nao_enviado', 'enviado', 'retornado_erro', 'nao_disponivel') NOT NULL DEFAULT 'nao_disponivel',
    status_resposta ENUM('pendente', 'respondido') NOT NULL DEFAULT 'pendente',
    telefone_whatsapp VARCHAR(30),
    data_importacao TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB");
$db->query('CREATE TABLE respostas (id INT PRIMARY KEY, cliente_os_id INT NOT NULL,
    FOREIGN KEY (cliente_os_id) REFERENCES clientes_os(id) ON DELETE CASCADE) ENGINE=InnoDB');

$clientes = new ClienteOS();
$cases = [
    ['nao_enviado', 'nao_enviado', 'pendente', 'cancelado_envio', 'cancelado_envio'],
    ['enviado', 'nao_enviado', 'pendente', 'enviado', 'cancelado_envio'],
    ['nao_enviado', 'retornado_erro', 'pendente', 'cancelado_envio', 'cancelado_envio'],
    ['retornado_erro', 'enviado', 'pendente', 'cancelado_envio', 'enviado'],
    ['nao_enviado', 'nao_disponivel', 'respondido', 'cancelado_envio', 'nao_disponivel'],
    ['retornado_erro', 'retornado_erro', 'pendente', 'cancelado_envio', 'cancelado_envio'],
    ['enviado', 'nao_disponivel', 'pendente', 'enviado', 'nao_disponivel'],
    ['cancelado_envio', 'retornado_erro', 'pendente', 'cancelado_envio', 'cancelado_envio'],
];
foreach ($cases as $index => [$email, $whatsapp, $resposta]) {
    $db->query(
        'INSERT INTO clientes_os (id, status_email, status_whatsapp, status_resposta, telefone_whatsapp) VALUES (?, ?, ?, ?, ?)',
        [$index + 1, $email, $whatsapp, $resposta, '5532999999999']
    );
}
$db->query('INSERT INTO respostas (id, cliente_os_id) VALUES (1, 5)');

if ($clientes->countUnsentNotifications() !== 7 || $clientes->cancelUnsentNotifications() !== 7) {
    throw new RuntimeException('Quantidade de registros cancelados incorreta.');
}
foreach ($cases as $index => [, , , $email, $whatsapp]) {
    $row = $clientes->findById($index + 1);
    if ($row['status_email'] !== $email || $row['status_whatsapp'] !== $whatsapp) {
        throw new RuntimeException('Status incorreto no caso ' . ($index + 1));
    }
}
if ($clientes->countUnsentNotifications() !== 0 || $clientes->cancelUnsentNotifications() !== 0
    || $db->fetchOne('SELECT COUNT(*) AS total FROM respostas')['total'] !== 1) {
    throw new RuntimeException('Cancelamento repetido ou preservação de respostas incorretos.');
}
$pending = $clientes->getPendingNotifications();
if ($pending !== [] || $clientes->getWhatsappPending() !== []) {
    throw new RuntimeException('Canais cancelados não devem entrar na fila de envio.');
}
$db->query("INSERT INTO clientes_os (status_email, status_whatsapp, data_importacao) VALUES
    ('enviado', 'enviado', CURRENT_TIMESTAMP),
    ('enviado', 'enviado', DATE_SUB(CURRENT_DATE - INTERVAL (DAY(CURRENT_DATE) - 1) DAY, INTERVAL 1 DAY))");
if ($clientes->countMesAtual() !== 4) {
    throw new RuntimeException('O total mensal deve contar apenas pesquisas enviadas, uma vez por registro.');
}
echo "Cancelamento e migração: OK\n";
