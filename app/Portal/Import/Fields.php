<?php

namespace App\Portal\Import;

/**
 * Target fields for each import type, with the header names they are usually found under.
 * Headers are matched after normalising (upper case, letters and digits only), so "Sub-Category",
 * "SUB CATEGORY" and "subcategory" all match. Admins can override any mapping before publishing.
 */
class Fields
{
    /** type: date|money|text|bool|year|int */
    public const CONSUMPTION = [
        'claim_date' => ['Claim / service date', 'date', true, ['CLAIM DATE', 'SERVICE DATE', 'DATE OF SERVICE', 'TRANSACTION DATE', 'VISIT DATE']],
        'amount' => ['Actual consumption amount', 'money', true, ['AMOUNT PAID BY RISK CARRIER', 'PAID AMOUNT', 'AMOUNT PAID', 'ACTUAL AMOUNT', 'NET AMOUNT', 'APPROVED AMOUNT', 'CLAIM AMOUNT', 'AMOUNT']],
        'member_no' => ['Member number', 'text', false, ['INDIVIDUAL#', 'INDIVIDUAL', 'MEMBER #', 'MEMBER NO', 'MEMBER ID', 'CARD NO', 'MEMBER NUMBER']],
        'member_name' => ['Member name', 'text', false, ['INDIVIDUAL NAME', 'MEMBER NAME', 'ADHERENT NAME', 'EMPLOYEE NAME', 'NAME']],
        'staff_no' => ['Staff number', 'text', false, ['STAFF#', 'STAFF NO', 'STAFF NUMBER', 'EMPLOYEE NO', 'EMP NO', 'EMPLOYEE ID']],
        'relation' => ['Relation (principal / dependent)', 'text', false, ['RELATION', 'RELATIONSHIP', 'MEMBER TYPE']],
        'gender' => ['Gender', 'text', false, ['GENDER', 'SEX']],
        'birth_year' => ['Year of birth', 'year', false, ['DATE OF BIRTH', 'YEAR OF BIRTH', 'D.O.B', 'DOB', 'BIRTH DATE']],
        'plan' => ['Plan', 'text', false, ['TECSHEET NAME', 'PLAN', 'PLAN NAME', 'TSNAME', 'SCHEME']],
        'class' => ['Class', 'text', false, ['CLASS', 'INSURANCE CLASS']],
        'coverage_code' => ['Coverage / benefit code', 'text', false, ['COVERAGE', 'COVERAGE CODE', 'BENEFIT', 'BENEFIT CODE']],
        'sub_category' => ['Sub-category', 'text', false, ['SUB-CATEGORY', 'SUB CATEGORY', 'SUBCATEGORY', 'SERVICE TYPE']],
        'medical_category' => ['Medical category (body system / SMQ)', 'text', false, ['RELATED SMQ', 'MEDICAL CATEGORY', 'CATEGORY', 'BODY SYSTEM']],
        'icd_code' => ['ICD code', 'text', false, ['ICD CODE', 'ICD', 'ICD10', 'ICD-10', 'ICD 10 CODE']],
        'diagnosis' => ['Diagnosis', 'text', false, ['INITIAL/MAJOR DISEASE', 'DIAGNOSIS', 'DISEASE', 'DIAGNOSIS DESCRIPTION']],
        'provider' => ['Provider', 'text', false, ['PROVIDER', 'PROVIDER NAME', 'HOSPITAL', 'FACILITY']],
        'claim_status' => ['Claim status', 'text', false, ['VALIDATION FLAG', 'CLAIM STATUS', 'STATUS']],
        'deletion_date' => ['Member deletion date', 'date', false, ['ADHERENT DELETION DATE', 'DELETION DATE', 'TERMINATION DATE']],
        'is_emergency' => ['Emergency (yes/no)', 'bool', false, ['EMERGENCY']],
        'is_chronic' => ['Chronic (yes/no)', 'bool', false, ['CHRONIC_POSTING', 'CHRONIC POSTING', 'CHRONIC']],
        'is_reimbursement' => ['Reimbursement (yes/no)', 'bool', false, ['REIMBURSEMENT']],
        'confinement_type' => ['Confinement type (in-patient)', 'text', false, ['CONFINEMENT TYPE', 'ADMISSION TYPE']],
        // V5.1: the line's own region / branch as written by the insurer (kept raw; mapped through approved region values).
        'source_region' => ['Region / branch (as written in the file)', 'text', false, ['REFERENCE', 'REGION', 'BRANCH', 'LOCATION']],
        // Prepared workbooks: final amount = insurer amount + offline addition (both already in the file; nothing is computed).
        'amount_final' => ['Final adjusted amount (insurer amount + offline addition)', 'money', false, ['الاجمالي', 'الإجمالي', 'FINAL ADJUSTED AMOUNT', 'FINAL AMOUNT', 'ADJUSTED AMOUNT', 'AMOUNT AFTER OFFLINE']],
        'amount_offline' => ['Offline addition (included in the final amount)', 'money', false, ['زيادة ال10%', 'OFFLINE ADDITION', 'OFFLINE AMOUNT', 'OFFLINE INCREASE']],
        'exception_amount' => ['Exception amount', 'money', false, ['EXCEPTION_AMT', 'EXCEPTION AMOUNT']],
        'recovery_amount' => ['Recovery amount', 'money', false, ['RECOVERY_AMOUNT', 'RECOVERY AMOUNT']],
    ];

    public const MEMBERS = [
        'member_no' => ['Member number', 'text', false, ['INDIVIDUAL', 'INDIVIDUAL#', 'MEMBER NO', 'MEMBER ID', 'MEMBER NUMBER', 'CARD NO']],
        'principal_no' => ['Principal member number', 'text', false, ['PRINCIPLE', 'PRINCIPAL', 'PRINCIPAL NO']],
        'staff_no' => ['Staff number', 'text', false, ['STAFF#', 'STAFF NO', 'STAFF NUMBER', 'EMPLOYEE NO', 'EMPLOYEE ID']],
        'name' => ['Member name', 'text', true, ['ADHERENTNAME', 'ADHERENT NAME', 'MEMBER NAME', 'INDIVIDUAL NAME', 'NAME']],
        'relation' => ['Relation', 'text', false, ['RELATION', 'RELATIONSHIP']],
        'gender' => ['Gender', 'text', false, ['SEX', 'GENDER']],
        'age' => ['Age', 'int', false, ['AGE']],
        'plan' => ['Plan', 'text', false, ['TSNAME', 'PLAN', 'PLAN NAME', 'TECSHEET NAME']],
        'class' => ['Class', 'text', false, ['CLASS', 'INSURANCE CLASS']],
        'branch' => ['Branch / location', 'text', false, ['REFERENCECODE', 'REFERENCE CODE', 'BRANCH', 'LOCATION']],
        'is_employee' => ['Employee (Y/N)', 'bool', false, ['EMP', 'EMPLOYEE']],
        'first_eligibility_date' => ['First eligibility date', 'date', false, ['FIRSTELIGIBILITYDATE', 'FIRST ELIGIBILITY DATE']],
        'start_date' => ['Start date', 'date', false, ['STARTINGDATE', 'STARTING DATE', 'START DATE', 'EFFECTIVE DATE']],
        'expiry_date' => ['Expiry date', 'date', false, ['EXPIRY DATE', 'END DATE']],
        'endorsement_reason' => ['Endorsement reason', 'text', false, ['ENDORSEMENTREASON', 'ENDORSEMENT REASON']],
    ];

    /** Columns that are never imported because they are not needed for analytics (data minimisation). */
    public const NEVER_IMPORTED = ['NATIONAL ID #', 'NATIONAL ID', 'PHONE', 'MOBILE', 'D.O.B', 'FATHERNAME', 'NSSF', 'EMAIL', 'ADDRESS', 'TOTAL'];

    public static function for(string $type): array
    {
        return $type === 'members' ? self::MEMBERS : self::CONSUMPTION;
    }

    public static function norm(string $h): string
    {
        // Latin letters, digits, # and Arabic letters (alef forms unified), so Arabic headers can be matched too.
        $h = strtr(mb_strtoupper($h), ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي']);

        return preg_replace('/[^A-Z0-9#\x{0621}-\x{064A}]/u', '', $h) ?? '';
    }

    /** Best automatic mapping: field => header index (each header used once). */
    public static function guess(string $type, array $headers): array
    {
        $normalised = array_map(fn ($h) => self::norm((string) $h), $headers);
        $used = [];
        $map = [];
        foreach (self::for($type) as $field => [, , , $synonyms]) {
            foreach ($synonyms as $syn) {
                $idx = array_search(self::norm($syn), $normalised, true);
                if ($idx !== false && ! isset($used[$idx])) {
                    $map[$field] = $idx;
                    $used[$idx] = true;
                    break;
                }
            }
        }

        // Members file: date of birth is never stored, so it must not be picked up as anything else.
        return $map;
    }
}
