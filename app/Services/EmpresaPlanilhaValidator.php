<?php

namespace App\Services;

use RuntimeException;

class EmpresaPlanilhaValidator
{
    public static function validate(array $rows, string $codigoEmpresa): void
    {
        $codigoEmpresa = trim($codigoEmpresa);
        if ($codigoEmpresa === '') {
            throw new RuntimeException('Configure o código da empresa antes de importar a planilha.');
        }

        if (mb_strtolower(trim((string) ($rows[0][1] ?? '')), 'UTF-8') !== 'empresa') {
            throw new RuntimeException('A coluna B da planilha deve ter o cabeçalho Empresa.');
        }

        if (trim((string) ($rows[0][3] ?? '')) !== 'Nº O.S.') {
            throw new RuntimeException('A coluna D da planilha deve ter o cabeçalho Nº O.S.');
        }

        foreach (array_slice($rows, 1) as $index => $row) {
            if (trim((string) ($row[3] ?? '')) === '') {
                continue;
            }

            $codigo = trim((string) ($row[1] ?? ''));
            if ($codigo !== $codigoEmpresa) {
                throw new RuntimeException('Código da empresa ausente ou diferente na linha ' . ($index + 2) . '. Nenhum registro foi importado.');
            }
        }
    }
}
