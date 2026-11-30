<?php

require __DIR__ . '/../vendor/autoload.php';

use App\Services\EmpresaPlanilhaValidator;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

$sheet = new Spreadsheet();
$worksheet = $sheet->getActiveSheet();
$worksheet->setCellValue('B1', 'Empresa');
$worksheet->setCellValue('D1', 'Nº O.S.');
$worksheet->setCellValue('D2', '123');
$worksheet->setCellValue('B2', '001');
$worksheet->setCellValue('D4', '456');
$worksheet->setCellValue('B4', ' 001 ');
$worksheet->setCellValue('A5', 'Qtda O.S.');
$rows = $worksheet->toArray();
EmpresaPlanilhaValidator::validate($rows, '001');

$expectFailure = static function (array $data, string $code, string $message): void {
    try {
        EmpresaPlanilhaValidator::validate($data, $code);
    } catch (RuntimeException $e) {
        if (str_contains($e->getMessage(), $message)) {
            return;
        }
        throw $e;
    }
    throw new RuntimeException('A validação deveria rejeitar: ' . $message);
};

$expectFailure($rows, '', 'Configure o código');
$expectFailure([[null, 'Outra', null, 'Nº O.S.'], [null, '001', null, '123']], '001', 'coluna B');
$expectFailure([[null, 'Empresa', null, 'Outra']], '001', 'coluna D');
$expectFailure([[null, 'Empresa', null, 'Nº O.S.'], [null, '001', null, '123'], [null, '1', null, '456']], '001', 'linha 3');
$expectFailure([[null, 'Empresa', null, 'Nº O.S.'], [null, '001', null, '123'], [null, null, null, '456']], '001', 'linha 3');
EmpresaPlanilhaValidator::validate([[null, 'Empresa', null, 'Nº O.S.'], [null, '0', null, '123']], '0');
EmpresaPlanilhaValidator::validate([[null, 'Empresa', null, 'Nº O.S.'], ['Qtda O.S.', 'outra', null, '  ']], '001');
echo "Validação de empresa: OK\n";
