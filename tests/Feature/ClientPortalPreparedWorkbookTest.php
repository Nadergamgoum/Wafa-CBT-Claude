<?php

namespace Tests\Feature;

use App\Models\Portal\Claim;
use App\Models\Portal\Client;
use App\Models\Portal\ClientUser;
use App\Models\Portal\ImportBatch;
use App\Models\Portal\Period;
use App\Portal\AdjustedWorkbook;
use App\Portal\Import\Fields;
use App\Portal\Import\Importer;
use App\Portal\InsuranceMonths;
use App\Portal\Spreadsheet\Reader;
use App\Portal\Spreadsheet\XlsxWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\Support\SyntheticWorkbooks;
use Tests\TestCase;

/**
 * Prepared consumption workbooks: the insurer layout plus an offline-addition column and a final adjusted amount
 * (Arabic headers). The final amount is what clients see; original and offline stay admin-only. All data is synthetic.
 */
class ClientPortalPreparedWorkbookTest extends TestCase
{
    use RefreshDatabase;

    protected Client $client;

    protected Period $policy;

    protected function setUp(): void
    {
        parent::setUp();
        config(['portal.enabled' => true, 'portal.demo_data' => false, 'portal.offline_strategies' => []]);
        $this->travelTo('2026-12-20 10:00:00');
        InsuranceMonths::flush();
        Storage::fake(Importer::DISK);
        Artisan::call('portal:provision-client', ['slug' => 'kazyon', 'name' => 'Kazyon', '--ar' => 'كازيون']);
        $this->client = Client::where('slug', 'kazyon')->firstOrFail();
        $this->policy = Period::create(['client_id' => $this->client->id, 'name' => 'Policy', 'starts_on' => '2026-04-25', 'ends_on' => '2027-04-29']);
    }

    /**
     * @param  array<int, array{0:string,1:float,2:?float,3:?float}>  $lines  [claim date, original, offline, final]
     */
    protected function workbook(array $lines, bool $prepared = true): string
    {
        $data = SyntheticWorkbooks::consumptionRows(count($lines));
        $h = array_flip(SyntheticWorkbooks::CONSUMPTION_HEADERS);
        $headers = SyntheticWorkbooks::CONSUMPTION_HEADERS;
        if ($prepared) {
            $headers = array_merge($headers, ['Month', 'زيادة ال10%', 'الاجمالي']);
        }
        $rows = [];
        foreach ($data['rows'] as $i => $r) {
            [$date, $orig, $off, $final] = $lines[$i];
            $r[$h['CLAIM DATE']] = $date;
            $r[$h['AMOUNT PAID BY RISK CARRIER']] = $orig;
            if ($prepared) {
                $r[] = 'M';
                $r[] = $off;
                $r[] = $final;
            }
            $rows[] = $r;
        }
        $tmp = tempnam(sys_get_temp_dir(), 'pw').'.xlsx';
        XlsxWriter::write($tmp, 'الاستهلاكات', $headers, $rows);
        $path = Importer::DIR.'/'.uniqid().'.xlsx';
        Storage::disk(Importer::DISK)->put($path, file_get_contents($tmp));
        @unlink($tmp);

        return $path;
    }

    protected function stage(array $months, string $path, string $mode = 'replace'): ImportBatch
    {
        $span = InsuranceMonths::span($this->policy->months(), $months);

        return Importer::stage(ImportBatch::create(['client_id' => $this->client->id, 'period_id' => $this->policy->id, 'type' => 'consumption',
            'status' => 'staged', 'stored_path' => $path, 'original_name' => 'prepared-'.uniqid().'.xlsx', 'import_mode' => $mode, 'months' => $months,
            'file_sha256' => hash('sha256', Storage::disk(Importer::DISK)->get($path)),
            'reporting_start' => $span['start'], 'reporting_end' => $span['end'], 'data_through' => min($span['end'], '2026-12-20')]));
    }

    protected function published()
    {
        return Claim::query()->where('period_id', $this->policy->id)->where('published', true);
    }

    protected function user(): ClientUser
    {
        return ClientUser::create(['client_id' => $this->client->id, 'name' => 'U', 'email' => uniqid().'@example.com', 'password' => 'Test-password-2026', 'role' => 'client_admin']);
    }

    public function test_arabic_offline_and_final_columns_are_recognised(): void
    {
        $headers = array_merge(SyntheticWorkbooks::CONSUMPTION_HEADERS, ['Month', 'زيادة ال10%', 'الإجمالي']);
        $map = Fields::guess('consumption', $headers);
        $this->assertSame(count($headers) - 2, $map['amount_offline']);
        $this->assertSame(count($headers) - 1, $map['amount_final']);
        $this->assertSame(array_search('AMOUNT PAID BY RISK CARRIER', $headers, true), $map['amount']);
        $this->assertSame(Fields::norm('الاجمالي'), Fields::norm('الإجمالي'));
        $this->assertSame('', Fields::norm('  % '));
    }

    public function test_final_amount_is_the_client_figure_and_breakdown_stays_admin_only(): void
    {
        $b = $this->stage([1, 2, 3, 4], $this->workbook([
            ['2026-05-01', 100.5, null, 100.5],
            ['2026-06-01', 0, null, 0],
            ['2026-07-30', 123.4567, 12.3457, 135.8024],
            ['2026-08-10', 50, 5, 55],
        ]));
        $s = $b->stats;
        $this->assertSame(4, $s['rows_valid']);
        $this->assertSame(0, $s['rows_invalid']);
        $this->assertEqualsWithDelta(273.9567, $s['breakdown']['original'], 0.00001);
        $this->assertEqualsWithDelta(17.3457, $s['breakdown']['offline'], 0.00001);
        $this->assertEqualsWithDelta(291.3024, $s['breakdown']['final'], 0.00001);
        $this->assertSame(2, $s['breakdown']['lines_with_offline']);
        $this->assertTrue($s['reconciles']);

        Importer::publish($b);
        $this->assertEqualsWithDelta(291.3024, (float) $this->published()->sum('amount'), 0.00001);
        $this->assertEqualsWithDelta(273.9567, (float) $this->published()->sum('amount_original'), 0.00001);
        $this->assertEqualsWithDelta(17.3457, (float) $this->published()->sum('amount_offline'), 0.00001);
        $this->assertSame(0, $this->published()->where('is_estimate', true)->count(), 'Offline is part of the line, never an extra estimate line');

        $u = $this->user();
        $ov = $this->actingAs($u->fresh(), 'client')->postJson('/client/api/overview')->assertOk();
        $this->assertEqualsWithDelta(291.30, $ov->json('kpis.total'), 0.001); // final, offline not added twice
        $this->assertSame(4, $ov->json('kpis.lines'));
        foreach (['overview', 'summary', 'people', 'families'] as $ep) {
            $body = $this->actingAs($u->fresh(), 'client')->postJson('/client/api/'.$ep)->getContent();
            $this->assertStringNotContainsStringIgnoringCase('amount_original', $body, $ep);
            $this->assertStringNotContainsStringIgnoringCase('amount_offline', $body, $ep);
            $this->assertStringNotContainsStringIgnoringCase('offline', $body, $ep);
        }
        foreach (['/client/dashboard', '/client/analysis'] as $page) {
            $html = $this->actingAs($u->fresh(), 'client')->get($page)->assertOk()->getContent();
            // V5.1/V5.2: only the owner-approved estimate notice (short line + popover text) may mention it.
            foreach (['en', 'ar'] as $loc) {
                foreach ((array) __('portal.est', [], $loc) as $text) {
                    $html = str_replace([$text, trim(json_encode($text, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE), '"'), e($text)], '', $html);
                }
            }
            $html = str_replace('wire\\:offline', '', $html);
            $this->assertStringNotContainsStringIgnoringCase('offline', $html, $page);
        }
    }

    public function test_rows_where_original_plus_offline_differs_from_final_are_rejected(): void
    {
        $b = $this->stage([1], $this->workbook([
            ['2026-05-01', 100, 10, 110],
            ['2026-05-02', 100, 10, 110.01],
            ['2026-05-03', 100, null, null],
            ['2026-05-04', 100, -1, 99],
        ]));
        $this->assertSame(1, $b->stats['rows_valid']);
        $this->assertSame(3, $b->stats['rows_invalid']);
        $messages = array_column($b->issues, 'message');
        $this->assertContains('Original amount + offline addition does not equal the final amount', $messages);
        $this->assertContains('Final adjusted amount missing', $messages);
        $this->assertContains('Negative offline addition', $messages);
    }

    public function test_an_offline_column_without_a_final_amount_blocks_the_import(): void
    {
        $path = $this->workbook([['2026-05-01', 100, 10, 110]]);
        $headers = Reader::read(Storage::disk(Importer::DISK)->path($path))['headers'];
        $map = Fields::guess('consumption', $headers);
        unset($map['amount_final']);
        $span = InsuranceMonths::span($this->policy->months(), [1]);
        $b = Importer::stage(ImportBatch::create(['client_id' => $this->client->id, 'period_id' => $this->policy->id, 'type' => 'consumption',
            'status' => 'staged', 'stored_path' => $path, 'original_name' => 'x.xlsx', 'import_mode' => 'replace', 'months' => [1],
            'file_sha256' => 'x', 'reporting_start' => $span['start'], 'reporting_end' => $span['end'], 'data_through' => $span['end']]), $map);
        $this->assertSame(0, $b->stats['rows_valid']);
        $this->assertStringContainsString('Final adjusted amount', $b->issues[0]['message']);
    }

    public function test_six_month_replacement_supersedes_months_one_to_three_once_and_rolls_back(): void
    {
        // Existing: months 1–3 from the plain insurer layout, plus a month 7 that must stay untouched.
        Importer::publish($this->stage([1, 2, 3], $this->workbook([['2026-05-01', 100, null, null], ['2026-06-01', 200, null, null], ['2026-07-01', 300, null, null]], false), 'incremental'));
        Importer::publish($this->stage([7], $this->workbook([['2026-11-01', 70, null, null]], false), 'incremental'));
        $m7 = $this->published()->where('month_index', 7)->pluck('id')->all();
        $this->assertEqualsWithDelta(670, (float) $this->published()->sum('amount'), 0.0001);

        $b = $this->stage([1, 2, 3, 4, 5, 6], $this->workbook([
            ['2026-05-01', 100, null, 100], ['2026-06-01', 200, null, 200], ['2026-07-01', 300, null, 300],
            ['2026-08-01', 40, 4, 44], ['2026-09-01', 50, 5, 55], ['2026-10-01', 60, 6, 66],
        ]));
        Importer::publish($b);
        $this->assertSame(7, $this->published()->count(), 'Months 1–3 replaced, not duplicated');
        foreach ([1 => 100, 2 => 200, 3 => 300, 4 => 44, 5 => 55, 6 => 66, 7 => 70] as $m => $amt) {
            $this->assertEqualsWithDelta($amt, (float) $this->published()->where('month_index', $m)->sum('amount'), 0.0001, "month $m");
        }
        $this->assertSame($m7, $this->published()->where('month_index', 7)->pluck('id')->all());
        $this->assertSame(3, Claim::query()->where('superseded_by', $b->id)->count());
        $this->assertSame('2026-04-25', $this->policy->fresh()->starts_on->toDateString());
        $this->assertSame('2027-04-29', $this->policy->fresh()->ends_on->toDateString());

        Importer::rollback($b->fresh());
        $this->assertSame(4, $this->published()->count());
        $this->assertEqualsWithDelta(670, (float) $this->published()->sum('amount'), 0.0001);
        $this->assertSame(0, $this->published()->whereNotNull('amount_original')->count());
    }

    public function test_admin_workbook_keeps_original_offline_and_final_in_their_own_columns(): void
    {
        Importer::publish($this->stage([4], $this->workbook([['2026-07-30', 123.4567, 12.3457, 135.8024], ['2026-08-01', 10, 1, 11]])));
        $export = AdjustedWorkbook::prepare($this->client->id, $this->policy->id, [4], null);
        $this->assertTrue($export->reconciles);
        $sheet = Reader::read(AdjustedWorkbook::path($export));
        $col = array_flip($sheet['headers']);
        $first = $sheet['rows'][0];
        $this->assertEqualsWithDelta(123.4567, (float) $first[$col['AMOUNT PAID BY RISK CARRIER']], 0.00001);
        $this->assertEqualsWithDelta(12.3457, (float) $first[$col['زيادة ال10%']], 0.00001);
        $this->assertEqualsWithDelta(135.8024, (float) $first[$col['الاجمالي']], 0.00001);
    }
}
