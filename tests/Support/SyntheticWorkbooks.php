<?php

namespace Tests\Support;

use App\Portal\Spreadsheet\XlsxWriter;

/**
 * Builds small, entirely fictional workbooks that follow the column layout of the
 * insurer exports (consumption .xlsx and the tab-separated "members .xls").
 * No real names, staff numbers or diagnoses are used.
 */
class SyntheticWorkbooks
{
    public const CONSUMPTION_HEADERS = ['CONTRACT #', 'INDIVIDUAL#', 'TECSHEET#', 'TECSHEET NAME', 'INDIVIDUAL NAME', 'RELATION', 'DATE OF BIRTH',
        'SCORE', 'STAFF#', 'CLASS', 'COINS', 'GENDER', 'ADHERENT EFFECTIVE DATE', 'ADHERENT DELETION DATE', 'UNDERWRITING FLAG', 'CD',
        'RELATED SMQ', 'EXTERNAL #', 'EXPIRY DATE', 'REFERENCE2', 'REFERENCE', 'COVERAGE', 'CLAIM DATE', 'ICD CODE', 'VALIDATION FLAG',
        'INITIAL/MAJOR DISEASE', 'SUB-CATEGORY', 'SOAP SEQUENCE', 'VISA TYPE', 'STATUS TYPE', 'STATUS REASON DESCRIPTION', 'CONFINEMENT TYPE',
        'ADMISSION CLASS', 'Chronic_Posting', 'DISCHARGE DATE', 'PROVIDER', 'RELATED DRC', 'RECOVERY_AMOUNT', 'AMOUNT PAID BY RISK CARRIER',
        'EXCEPTION_AMT', 'REIMBURSEMENT', 'DRC CODE', 'REFERENCE #', 'REFERENCE DATE', 'EMERGENCY'];

    public const MEMBER_HEADERS = ['EXPIRY DATE', 'EXTERNAL REFERENCE', 'OLDPOLICYNUMBER', 'REFERENCE2', 'REFERENCECODE', 'CONTNBRD', 'T.S', 'TSNAME',
        'PHONE', 'PRINCIPLE', 'PRINCIPLENAME', 'ADHERENTNAME', 'INDIVIDUAL', 'FATHERNAME', 'ENDORSEMENTREASON', 'FIRSTELIGIBILITYDATE',
        'STARTINGDATE', 'D.O.B', 'RELATION', 'SEX', 'AGE', 'NATIONALITYCODE', 'NATIONALITYDESCRIPTION', 'STAFF#', 'NSSF', 'EMP',
        'NATIONAL ID #', 'UWFLAGS', 'GR', 'COVERAGE', 'C_ADMFEES_CCF', 'TOTAL', 'COUNTRY', 'MARITALSTATUSDESC', 'NOMINATED',
        'DRC NOMINATED', 'VIP', 'BRANCH', 'COV_ADMFEES_CCF'];

    /** @return array{rows: list<array>, total: float} amounts are deterministic so totals can be asserted. */
    public static function consumptionRows(int $n = 40, int $offset = 0): array
    {
        $subs = ['Prescription Medicine', 'Doctors Visit', 'Ambulatory', 'Dental', 'Optical', 'In-Hospital'];
        $rows = [];
        $total = 0.0;
        for ($i = 0; $i < $n; $i++) {
            $k = $i + $offset;
            $amount = 100 + (($k * 75) % 1800) / 2;
            $total += $amount;
            $row = array_fill_keys(self::CONSUMPTION_HEADERS, null);
            $row['CONTRACT #'] = 'TEST-1';
            $row['INDIVIDUAL#'] = 900000 + ($k % 12);
            $row['TECSHEET NAME'] = 'Plan '.chr(65 + $k % 3);
            $row['INDIVIDUAL NAME'] = 'TEST PERSON '.($k % 12);
            $row['RELATION'] = $k % 4 === 0 ? 'SPOUSE' : 'PRINCIPAL';
            $row['DATE OF BIRTH'] = 1980 + $k % 20;
            $row['STAFF#'] = (string) (5000 + $k % 12);
            $row['CLASS'] = $k % 2 ? 'A' : 'B';
            $row['GENDER'] = $k % 2 ? 'M' : 'F';
            $row['RELATED SMQ'] = $k % 2 ? 'Respiratory' : 'Digestive';
            $row['COVERAGE'] = 'TST'.($k % 5);
            $row['CLAIM DATE'] = sprintf('2026-%02d-%02d', 1 + $k % 11, 1 + $k % 27);
            $row['ICD CODE'] = $k % 2 ? 'J06.9' : 'K29.7';
            $row['VALIDATION FLAG'] = $k % 5 ? 'Validated' : 'Un-Validated';
            $row['INITIAL/MAJOR DISEASE'] = $k % 2 ? 'Acute upper respiratory infection' : 'Gastritis, unspecified';
            $row['SUB-CATEGORY'] = $subs[$k % count($subs)];
            $row['PROVIDER'] = 'Test Provider '.($k % 4);
            $row['AMOUNT PAID BY RISK CARRIER'] = $amount;
            $row['EMERGENCY'] = $k % 9 === 0 ? 'YES' : 'NO';
            $rows[] = array_values($row);
        }

        return ['rows' => $rows, 'total' => round($total, 2)];
    }

    public static function consumptionXlsx(string $path, int $n = 40, int $offset = 0, array $extraRows = []): float
    {
        $data = self::consumptionRows($n, $offset);
        XlsxWriter::write($path, 'Sheet1', self::CONSUMPTION_HEADERS, array_merge($data['rows'], $extraRows));

        return $data['total'];
    }

    /** Tab-separated, CRLF, Windows-1256 text saved with an .xls name — like the insurer's members export. */
    public static function membersTsv(string $path, int $n = 20): void
    {
        $lines = [implode("\t", self::MEMBER_HEADERS)];
        for ($i = 0; $i < $n; $i++) {
            $r = array_fill_keys(self::MEMBER_HEADERS, '');
            $r['EXPIRY DATE'] = '09/01/2027';
            $r['REFERENCECODE'] = 'BR'.($i % 3);
            $r['TSNAME'] = 'Plan '.chr(65 + $i % 3);
            $r['PHONE'] = '0100000000'.$i;
            $r['PRINCIPLE'] = (string) (800000 + intdiv($i, 2) * 2);
            $r['ADHERENTNAME'] = $i === 3 ? 'عضو تجريبي' : 'TEST MEMBER '.$i;
            $r['INDIVIDUAL'] = (string) (800000 + $i);
            $r['STARTINGDATE'] = '10/01/2026';
            $r['FIRSTELIGIBILITYDATE'] = '10/01/2026';
            $r['D.O.B'] = '01/01/1990';
            $r['RELATION'] = $i % 2 ? 'SPOUSE' : 'PRINCIPAL';
            $r['SEX'] = $i % 2 ? 'F' : 'M';
            $r['AGE'] = (string) (30 + $i);
            $r['STAFF#'] = (string) (7000 + intdiv($i, 2));
            $r['EMP'] = $i % 2 ? 'N' : 'Y';
            $r['NATIONAL ID #'] = '29000000000000';
            $lines[] = implode("\t", $r);
        }
        file_put_contents($path, iconv('UTF-8', 'WINDOWS-1256', implode("\r\n", $lines)."\r\n"));
    }
}
