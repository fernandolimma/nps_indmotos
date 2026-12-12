<?php

namespace App\Models;

use App\Core\Database;

class ClienteOS
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ensureSchema();
    }

    private function ensureSchema(): void
    {
        if (!$this->db->columnExists('clientes_os', 'telefone_whatsapp')) {
            $this->db->query(
                'ALTER TABLE clientes_os ADD COLUMN telefone_whatsapp VARCHAR(30) NULL AFTER email_cliente'
            );
        }

        if (!$this->db->columnExists('clientes_os', 'status_whatsapp')) {
            $this->db->query(
                "ALTER TABLE clientes_os ADD COLUMN status_whatsapp ENUM('nao_enviado', 'enviado', 'retornado_erro', 'nao_disponivel', 'cancelado_envio') NOT NULL DEFAULT 'nao_disponivel' AFTER status_email"
            );
        }

        foreach ([
            'status_email' => "ENUM('nao_enviado', 'enviado', 'retornado_erro', 'cancelado_envio') NOT NULL DEFAULT 'nao_enviado'",
            'status_whatsapp' => "ENUM('nao_enviado', 'enviado', 'retornado_erro', 'nao_disponivel', 'cancelado_envio') NOT NULL DEFAULT 'nao_disponivel'"
        ] as $column => $definition) {
            $info = $this->db->fetchOne(
                'SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                ['clientes_os', $column]
            );
            if ($info === null) {
                throw new \RuntimeException("Coluna clientes_os.$column não encontrada.");
            }
            if (!str_contains($info['COLUMN_TYPE'], "'cancelado_envio'")) {
                $this->db->query("ALTER TABLE clientes_os MODIFY COLUMN $column $definition");
            }
        }

        if (!$this->db->columnExists('clientes_os', 'whatsapp_enviado_em')) {
            $this->db->query(
                'ALTER TABLE clientes_os ADD COLUMN whatsapp_enviado_em DATETIME NULL'
            );
        }
    }

    public function getWhatsappPending(): array
    {
        return $this->db->fetchAll(
            "SELECT id
             FROM clientes_os
             WHERE status_whatsapp IN ('nao_enviado', 'retornado_erro')
               AND telefone_whatsapp IS NOT NULL
               AND telefone_whatsapp <> ''
             ORDER BY data_importacao, id"
        );
    }

    public function countWhatsappSentToday(): int
    {
        $result = $this->db->fetchOne(
            'SELECT COUNT(*) AS total FROM clientes_os WHERE DATE(whatsapp_enviado_em) = ?',
            [date('Y-m-d')]
        );

        return (int) ($result['total'] ?? 0);
    }

    public function markWhatsappUnavailableByPhone(string $key): void
    {
        $rows = $this->db->fetchAll(
            "SELECT id, telefone_whatsapp
             FROM clientes_os
             WHERE status_whatsapp IN ('nao_enviado', 'retornado_erro')
               AND telefone_whatsapp IS NOT NULL AND telefone_whatsapp <> ''"
        );

        foreach ($rows as $row) {
            try {
                if (WhatsappOptOut::key((string) $row['telefone_whatsapp']) === $key) {
                    $this->updateStatusWhatsapp((int) $row['id'], 'nao_disponivel');
                }
            } catch (\Throwable) {
                continue;
            }
        }
    }

    public function create(array $data): int
    {
        return $this->db->insert('clientes_os', $data);
    }

    public function findByToken(string $token): ?array
    {
        return $this->db->fetchOne(
            'SELECT * FROM clientes_os WHERE token_unico = ?',
            [$token]
        );
    }

    public function findById(int $id): ?array
    {
        return $this->db->fetchOne(
            'SELECT * FROM clientes_os WHERE id = ?',
            [$id]
        );
    }

    public function getPendingNotifications(): array
    {
        return $this->db->fetchAll(
            "SELECT *
             FROM clientes_os
             WHERE status_email IN ('nao_enviado', 'retornado_erro')
                OR status_whatsapp IN ('nao_enviado', 'retornado_erro')
             ORDER BY data_importacao, id"
        );
    }

    public function getPendingImportedData(): array
    {
        return $this->db->fetchAll(
            "SELECT *
             FROM clientes_os
            WHERE (
                   status_email IN ('nao_enviado', 'retornado_erro')
                   OR status_whatsapp IN ('nao_enviado', 'retornado_erro')
                  )
              AND status_resposta = 'pendente'
            ORDER BY data_importacao DESC, id DESC"
        );
    }

    public function countUnsentNotifications(): int
    {
        $result = $this->db->fetchOne(
            "SELECT COUNT(*) AS total FROM clientes_os
             WHERE status_email IN ('nao_enviado', 'retornado_erro')
                OR status_whatsapp IN ('nao_enviado', 'retornado_erro')"
        );
        return (int) $result['total'];
    }

    public function cancelUnsentNotifications(): int
    {
        return $this->db->query(
            "UPDATE clientes_os
             SET status_email = CASE WHEN status_email IN ('nao_enviado', 'retornado_erro') THEN 'cancelado_envio' ELSE status_email END,
                 status_whatsapp = CASE WHEN status_whatsapp IN ('nao_enviado', 'retornado_erro') THEN 'cancelado_envio' ELSE status_whatsapp END
             WHERE status_email IN ('nao_enviado', 'retornado_erro')
                OR status_whatsapp IN ('nao_enviado', 'retornado_erro')"
        )->rowCount();
    }

    public function updateStatusEmail(int $id, string $status): int
    {
        return $this->db->update(
            'clientes_os',
            ['status_email' => $status],
            'id = :id',
            ['id' => $id]
        );
    }

    public function updateStatusWhatsapp(int $id, string $status): int
    {
        return $this->db->update(
            'clientes_os',
            $status === 'enviado'
                ? ['status_whatsapp' => $status, 'whatsapp_enviado_em' => date('Y-m-d H:i:s')]
                : ['status_whatsapp' => $status],
            'id = :id',
            ['id' => $id]
        );
    }

    public function updateStatusResposta(int $id, string $status): int
    {
        return $this->db->update(
            'clientes_os',
            ['status_resposta' => $status],
            'id = :id',
            ['id' => $id]
        );
    }

    public function getRespondidasPaginated(int $page = 1, int $perPage = 20, ?string $dataInicial = null, ?string $dataFinal = null): array
    {
        $offset = ($page - 1) * $perPage;
        [$where, $params] = $this->filtroPeriodoRelatorio($dataInicial, $dataFinal);
        $where[] = "c.status_resposta = 'respondido'";
        $whereSql = implode(' AND ', $where);

        $items = $this->db->fetchAll(
            "SELECT c.*, 
                (
                    SELECT ROUND(AVG(r.nota), 2)
                    FROM respostas r
                    WHERE r.cliente_os_id = c.id
                      AND r.nota IS NOT NULL
                ) as nota_nps
             FROM clientes_os c 
             WHERE {$whereSql}
             ORDER BY c.data_importacao DESC
             LIMIT ? OFFSET ?",
            array_merge($params, [$perPage, $offset])
        );

        $total = $this->db->fetchOne(
            "SELECT COUNT(*) as total FROM clientes_os c 
             WHERE {$whereSql}",
            $params
        );

        return [
            'items' => $items,
            'total' => (int) ($total['total'] ?? 0),
            'pages' => max(1, (int) ceil(((int) ($total['total'] ?? 0)) / $perPage)),
            'current_page' => $page,
            'per_page' => $perPage,
            'data_inicial' => $dataInicial,
            'data_final' => $dataFinal
        ];
    }

    public function getIndicadoresRelatorio(?string $dataInicial = null, ?string $dataFinal = null): array
    {
        [$where, $params] = $this->filtroPeriodoRelatorio($dataInicial, $dataFinal);
        $whereSql = implode(' AND ', $where);
        $result = $this->db->fetchOne(
            "SELECT
                COUNT(CASE WHEN c.status_email = 'enviado' OR c.status_whatsapp = 'enviado' THEN 1 END) AS enviadas,
                COUNT(CASE WHEN c.status_resposta = 'respondido' THEN 1 END) AS respondidas,
                COUNT(CASE WHEN c.status_resposta = 'respondido' AND notas.nota_nps >= 9 THEN 1 END) AS promotoras,
                COUNT(CASE WHEN c.status_resposta = 'respondido' AND notas.nota_nps >= 7 AND notas.nota_nps < 9 THEN 1 END) AS neutras,
                COUNT(CASE WHEN c.status_resposta = 'respondido' AND notas.nota_nps < 7 THEN 1 END) AS detratoras
             FROM clientes_os c
             LEFT JOIN (
                SELECT cliente_os_id, ROUND(AVG(nota), 2) AS nota_nps
                FROM respostas WHERE nota IS NOT NULL GROUP BY cliente_os_id
             ) notas ON notas.cliente_os_id = c.id
             WHERE {$whereSql}",
            $params
        );

        return array_map('intval', $result);
    }

    private function filtroPeriodoRelatorio(?string $dataInicial, ?string $dataFinal): array
    {
        $where = [];
        $params = [];

        if (!empty($dataInicial)) {
            $where[] = 'DATE(c.data_importacao) >= ?';
            $params[] = $dataInicial;
        }

        if (!empty($dataFinal)) {
            $where[] = 'DATE(c.data_importacao) <= ?';
            $params[] = $dataFinal;
        }

        if (empty($dataInicial) && empty($dataFinal)) {
            $where[] = 'MONTH(c.data_importacao) = ?';
            $where[] = 'YEAR(c.data_importacao) = ?';
            $params[] = date('m');
            $params[] = date('Y');
        }

        return [$where, $params];
    }

    public function getPendentesRespostaPaginated(int $page = 1, int $perPage = 20, ?string $dataInicial = null, ?string $dataFinal = null): array
    {
        $offset = ($page - 1) * $perPage;
        $where = [
            "status_resposta = 'pendente'",
            "status_email = 'enviado'",
            "status_whatsapp = 'enviado'"
        ];
        $params = [];

        if (!empty($dataInicial)) {
            $where[] = 'DATE(data_importacao) >= ?';
            $params[] = $dataInicial;
        }

        if (!empty($dataFinal)) {
            $where[] = 'DATE(data_importacao) <= ?';
            $params[] = $dataFinal;
        }

        $whereSql = implode(' AND ', $where);

        $items = $this->db->fetchAll(
            "SELECT *
             FROM clientes_os
             WHERE {$whereSql}
             ORDER BY data_importacao DESC
             LIMIT ? OFFSET ?",
            array_merge($params, [$perPage, $offset])
        );

        $total = $this->db->fetchOne(
            "SELECT COUNT(*) AS total
             FROM clientes_os
             WHERE {$whereSql}",
            $params
        );

        return [
            'items' => $items,
            'total' => (int) ($total['total'] ?? 0),
            'pages' => max(1, (int) ceil(((int) ($total['total'] ?? 0)) / $perPage)),
            'current_page' => $page,
            'per_page' => $perPage,
            'data_inicial' => $dataInicial,
            'data_final' => $dataFinal
        ];
    }

    public function count(): int
    {
        $result = $this->db->fetchOne('SELECT COUNT(*) as total FROM clientes_os');
        return $result['total'];
    }

    public function countMesAtual(): int
    {
        $result = $this->db->fetchOne(
            "SELECT COUNT(*) AS total
             FROM clientes_os
             WHERE MONTH(data_importacao) = ?
               AND YEAR(data_importacao) = ?
               AND (status_email = 'enviado' OR status_whatsapp = 'enviado')",
            [date('m'), date('Y')]
        );

        return (int) ($result['total'] ?? 0);
    }

    public function countRespondidas(): int
    {
        $result = $this->db->fetchOne("SELECT COUNT(*) as total FROM clientes_os WHERE status_resposta = 'respondido'");
        return $result['total'];
    }

    public function countRespondidasMesAtual(): int
    {
        $result = $this->db->fetchOne(
            "SELECT COUNT(*) AS total
             FROM clientes_os
             WHERE status_resposta = 'respondido'
               AND MONTH(data_importacao) = ?
               AND YEAR(data_importacao) = ?",
            [date('m'), date('Y')]
        );

        return (int) ($result['total'] ?? 0);
    }

    public function countPendentes(): int
    {
        $result = $this->db->fetchOne(
            "SELECT COUNT(*) AS total
             FROM clientes_os
             WHERE status_email IN ('nao_enviado', 'retornado_erro')"
        );
        return $result['total'];
    }

    public function countWhatsappPendentes(): int
    {
        $result = $this->db->fetchOne(
            "SELECT COUNT(*) AS total
             FROM clientes_os
             WHERE status_whatsapp IN ('nao_enviado', 'retornado_erro')
               AND telefone_whatsapp IS NOT NULL
               AND telefone_whatsapp <> ''"
        );

        return (int) ($result['total'] ?? 0);
    }

    public function getEmailsComErroPaginated(int $page = 1, int $perPage = 20, ?string $dataInicial = null, ?string $dataFinal = null): array
    {
        $offset = ($page - 1) * $perPage;
        $where = ["status_email = 'retornado_erro'"];
        $params = [];

        if (!empty($dataInicial)) {
            $where[] = 'DATE(data_importacao) >= ?';
            $params[] = $dataInicial;
        }

        if (!empty($dataFinal)) {
            $where[] = 'DATE(data_importacao) <= ?';
            $params[] = $dataFinal;
        }

        $whereSql = implode(' AND ', $where);

        $items = $this->db->fetchAll(
            "SELECT *
             FROM clientes_os
             WHERE {$whereSql}
             ORDER BY data_importacao DESC
             LIMIT ? OFFSET ?",
            array_merge($params, [$perPage, $offset])
        );

        $total = $this->db->fetchOne(
            "SELECT COUNT(*) AS total
             FROM clientes_os
             WHERE {$whereSql}",
            $params
        );

        return [
            'items' => $items,
            'total' => (int) ($total['total'] ?? 0),
            'pages' => max(1, (int) ceil(((int) ($total['total'] ?? 0)) / $perPage)),
            'current_page' => $page,
            'per_page' => $perPage,
            'data_inicial' => $dataInicial,
            'data_final' => $dataFinal
        ];
    }

    public function getMediaNpsMesAtual(): ?float
    {
        $result = $this->db->fetchOne(
            "SELECT ROUND(AVG(r.nota), 2) AS media_nps
             FROM respostas r
             INNER JOIN clientes_os c ON c.id = r.cliente_os_id
             WHERE c.status_resposta = 'respondido'
               AND r.nota IS NOT NULL
               AND MONTH(r.data_resposta) = ?
               AND YEAR(r.data_resposta) = ?",
            [date('m'), date('Y')]
        );

        return isset($result['media_nps']) ? (float) $result['media_nps'] : null;
    }

    /**
     * @return array{
     *     media_nps: ?float,
     *     total_respostas: int,
     *     meses: list<array{mes: string, media_nps: ?float, total_respostas: int}>
     * }
     */
    public function getHistoricoNpsUltimosSeisMeses(): array
    {
        $primeiroDiaMesAtual = new \DateTimeImmutable('first day of this month');
        $inicio = $primeiroDiaMesAtual->modify('-5 months');
        $fim = $primeiroDiaMesAtual->modify('+1 month');
        $inicioChave = $inicio->format('Y-m');

        $resultados = $this->db->fetchAll(
            "SELECT DATE_FORMAT(r.data_resposta, '%Y-%m') AS mes,
                    SUM(r.nota) AS soma_notas,
                    COUNT(*) AS total_respostas
             FROM respostas r
             INNER JOIN clientes_os c ON c.id = r.cliente_os_id
             WHERE c.status_resposta = 'respondido'
               AND r.nota IS NOT NULL
               AND r.data_resposta >= ?
               AND r.data_resposta < ?
             GROUP BY DATE_FORMAT(r.data_resposta, '%Y-%m')
             ORDER BY mes",
            [
                $inicio->format('Y-m-d 00:00:00'),
                $fim->format('Y-m-d 00:00:00')
            ]
        );

        $resultadosPorMes = [];
        foreach ($resultados as $resultado) {
            $resultadosPorMes[$resultado['mes']] = $resultado;
        }

        $meses = [];
        $somaNotas = 0.0;
        $totalRespostas = 0;

        for ($offset = 0; $offset < 6; $offset++) {
            $dataMes = $inicio->modify("+{$offset} months");
            $chaveMes = $dataMes->format('Y-m');
            $resultado = $resultadosPorMes[$chaveMes] ?? null;
            $respostas = (int) ($resultado['total_respostas'] ?? 0);
            $somaMes = (float) ($resultado['soma_notas'] ?? 0);

            $meses[] = [
                'mes' => $chaveMes,
                'media_nps' => $respostas > 0 ? round($somaMes / $respostas, 2) : null,
                'total_respostas' => $respostas
            ];
            $somaNotas += $somaMes;
            $totalRespostas += $respostas;
        }

        return [
            'media_nps' => $totalRespostas > 0 ? round($somaNotas / $totalRespostas, 2) : null,
            'total_respostas' => $totalRespostas,
            'meses' => $meses
        ];
    }

    public function getMediaNotasDetratorasMesAtual(): ?float
    {
        $result = $this->db->fetchOne(
            "SELECT ROUND(AVG(pesquisa.nota_nps), 2) AS media_notas_detratoras
             FROM (
                SELECT c.id,
                       (
                           SELECT ROUND(AVG(r.nota), 2)
                           FROM respostas r
                           WHERE r.cliente_os_id = c.id
                             AND r.nota IS NOT NULL
                       ) AS nota_nps
                FROM clientes_os c
                WHERE c.status_resposta = 'respondido'
                  AND MONTH(c.data_importacao) = ?
                  AND YEAR(c.data_importacao) = ?
             ) AS pesquisa
             WHERE pesquisa.nota_nps IS NOT NULL
               AND pesquisa.nota_nps < 7",
            [date('m'), date('Y')]
        );

        return isset($result['media_notas_detratoras']) ? (float) $result['media_notas_detratoras'] : null;
    }
}
