<?php

require __DIR__ . '/../vendor/autoload.php';

use App\Core\Database;
use App\Models\ClienteOS;

if (!str_starts_with((string) getenv('DB_NAME'), 'nps_report_test_')) {
    throw new RuntimeException('Este teste exige um banco isolado nps_report_test_.');
}

$db = Database::getInstance();
$db->query("CREATE TABLE clientes_os (
    id INT PRIMARY KEY,
    status_email ENUM('nao_enviado', 'enviado', 'retornado_erro', 'cancelado_envio') NOT NULL,
    status_whatsapp ENUM('nao_enviado', 'enviado', 'retornado_erro', 'nao_disponivel', 'cancelado_envio') NOT NULL,
    status_resposta ENUM('pendente', 'respondido') NOT NULL,
    telefone_whatsapp VARCHAR(30),
    whatsapp_enviado_em DATETIME,
    data_importacao DATETIME NOT NULL
) ENGINE=InnoDB");
$db->query('CREATE TABLE respostas (id INT AUTO_INCREMENT PRIMARY KEY, cliente_os_id INT NOT NULL, nota INT NULL) ENGINE=InnoDB');

$current = date('Y-m-15 12:00:00');
$previous = (new DateTimeImmutable('first day of previous month'))->format('Y-m-15 12:00:00');
$cases = [
    [1, 'enviado', 'enviado', 'respondido', $current],
    [2, 'enviado', 'cancelado_envio', 'respondido', $current],
    [3, 'cancelado_envio', 'enviado', 'respondido', $current],
    [4, 'cancelado_envio', 'cancelado_envio', 'pendente', $current],
    [5, 'enviado', 'nao_disponivel', 'respondido', $current],
    [6, 'enviado', 'enviado', 'respondido', $previous],
    [7, 'enviado', 'nao_disponivel', 'pendente', $current],
    [8, 'nao_enviado', 'nao_disponivel', 'respondido', $current],
];
foreach ($cases as $case) {
    $db->query('INSERT INTO clientes_os (id, status_email, status_whatsapp, status_resposta, data_importacao) VALUES (?, ?, ?, ?, ?)', $case);
}
foreach ([[1, 10], [1, 8], [2, 8], [3, 6], [5, null], [6, 9], [7, 10], [8, 7]] as $resposta) {
    $db->query('INSERT INTO respostas (cliente_os_id, nota) VALUES (?, ?)', $resposta);
}

$clientes = new ClienteOS();
$expected = ['enviadas' => 5, 'respondidas' => 5, 'promotoras' => 1, 'neutras' => 2, 'detratoras' => 1];
if ($clientes->getIndicadoresRelatorio() !== $expected || $clientes->getRespondidasPaginated()['total'] !== 5) {
    throw new RuntimeException('Indicadores do mês não correspondem aos registros do relatório.');
}
$previousDate = substr($previous, 0, 10);
$expected = ['enviadas' => 1, 'respondidas' => 1, 'promotoras' => 1, 'neutras' => 0, 'detratoras' => 0];
if ($clientes->getIndicadoresRelatorio($previousDate, $previousDate) !== $expected
    || $clientes->getRespondidasPaginated(1, 20, $previousDate, $previousDate)['total'] !== 1) {
    throw new RuntimeException('Indicadores não respeitam o filtro de data.');
}
$expected = ['enviadas' => 0, 'respondidas' => 0, 'promotoras' => 0, 'neutras' => 0, 'detratoras' => 0];
if ($clientes->getIndicadoresRelatorio('2000-01-01', '2000-01-31') !== $expected) {
    throw new RuntimeException('Período vazio deve retornar indicadores zerados.');
}
foreach ([
    [9, 'enviado', 'enviado', 'pendente', $current],
    [10, 'enviado', 'enviado', 'pendente', $previous],
    [11, 'retornado_erro', 'enviado', 'pendente', $current],
    [12, 'enviado', 'retornado_erro', 'pendente', $current]
] as $case) {
    $db->query('INSERT INTO clientes_os (id, status_email, status_whatsapp, status_resposta, data_importacao) VALUES (?, ?, ?, ?, ?)', $case);
}
$pendentes = $clientes->getPendentesRespostaPaginated(1, 1);
if ($pendentes['total'] !== 1 || $pendentes['pages'] !== 1 || (int) $pendentes['items'][0]['id'] !== 9) {
    throw new RuntimeException('A lista padrão deve incluir somente pesquisas do mês atual enviadas por ambos os canais.');
}
$pendentes = $clientes->getPendentesRespostaPaginated(1, 20, $previousDate, $previousDate);
if ($pendentes['total'] !== 1 || (int) $pendentes['items'][0]['id'] !== 10) {
    throw new RuntimeException('O filtro de data das pesquisas não respondidas está incorreto.');
}
$pendentes = $clientes->getPendentesRespostaPaginated(1, 1, $previousDate, null);
if ($pendentes['total'] !== 2 || $pendentes['pages'] !== 2 || (int) $pendentes['items'][0]['id'] !== 9) {
    throw new RuntimeException('O filtro aberto e a paginação das pesquisas não respondidas estão incorretos.');
}
echo "Indicadores do relatório: OK\n";
