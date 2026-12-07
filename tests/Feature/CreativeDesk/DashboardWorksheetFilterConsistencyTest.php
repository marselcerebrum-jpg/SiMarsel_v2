<?php

namespace Tests\Feature\CreativeDesk;

use App\Models\Account;
use App\Models\Division;
use App\Models\Role;
use App\Repositories\CreativeDeskDashboardRepository;
use App\Support\CreativeDeskDashboardFilter;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardWorksheetFilterConsistencyTest extends TestCase
{
    use RefreshDatabase;

    private const FILTERS_ENDPOINT = '/api/creative-desk/dashboard/filters';

    private const KPI_ENDPOINT = '/api/creative-desk/dashboard/kpi';

    private const DEADLINES_ENDPOINT = '/api/creative-desk/dashboard/deadlines';

    private const PRODUCTION_QUEUE_ENDPOINT = '/api/creative-desk/dashboard/production-queue';

    private const EDITOR_CONTRIBUTION_ENDPOINT = '/api/creative-desk/dashboard/editor-contributions';

    private const WORKSHEET_ENDPOINT = '/api/creative-desk/contents';

    private Account $admin;

    private Division $marketing;

    private Division $creative;

    private Division $operations;

    private Account $mktStaff;

    private Account $crtEditor;

    private Account $crtEditorSecond;

    private Account $crtInactive;

    private Account $opsAccount;

    private Account $noDivisionAccount;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.timezone' => 'Asia/Jakarta']);
        $this->travelTo(CarbonImmutable::create(2026, 12, 10, 10, 0, 0, 'Asia/Jakarta'));

        $this->seed(DatabaseSeeder::class);

        $this->admin = Account::where('username', 'admin')->firstOrFail();

        $this->marketing = Division::create(['code_division' => 'MKT', 'name' => 'Marketing']);
        $this->creative = Division::create(['code_division' => 'CRT', 'name' => 'Creative']);
        $this->operations = Division::create(['code_division' => 'OPS', 'name' => 'Operations']);

        $employeeRoleId = Role::where('code_role', Role::EMPLOYEE)->value('id');

        $this->mktStaff = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->marketing->id,
            'fullname' => 'Ayu Marketing',
            'username' => 'ayu.mkt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->crtEditor = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->creative->id,
            'fullname' => 'Dimas Creative',
            'username' => 'dimas.crt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->crtEditorSecond = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->creative->id,
            'fullname' => 'Fajar Creative',
            'username' => 'fajar.crt',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->crtInactive = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->creative->id,
            'fullname' => 'Sinta Eks Creative',
            'username' => 'sinta.off',
            'password' => 'Secret123!',
            'is_active' => false,
        ]);

        $this->opsAccount = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => $this->operations->id,
            'fullname' => 'Rudi Ops',
            'username' => 'rudi.ops',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);

        $this->noDivisionAccount = Account::create([
            'role_id' => $employeeRoleId,
            'division_id' => null,
            'fullname' => 'Tono Tanpa Divisi',
            'username' => 'tono.null',
            'password' => 'Secret123!',
            'is_active' => true,
        ]);
    }

    public function test_shared_filter_contract_auth_and_validation_errors_match_between_dashboard_and_worksheet(): void
    {
        $allEndpoints = [
            self::FILTERS_ENDPOINT,
            self::KPI_ENDPOINT,
            self::DEADLINES_ENDPOINT,
            self::PRODUCTION_QUEUE_ENDPOINT,
            self::EDITOR_CONTRIBUTION_ENDPOINT,
            self::WORKSHEET_ENDPOINT,
        ];

        foreach ($allEndpoints as $endpoint) {
            $this->getJson($endpoint)
                ->assertUnauthorized()
                ->assertJson(['message' => 'Silakan login terlebih dahulu.']);
        }

        $this->actingAs($this->admin);

        $filteredEndpoints = [
            self::KPI_ENDPOINT,
            self::DEADLINES_ENDPOINT,
            self::PRODUCTION_QUEUE_ENDPOINT,
            self::EDITOR_CONTRIBUTION_ENDPOINT,
            self::WORKSHEET_ENDPOINT,
        ];

        $invalidCases = [
            ['?month=2026-12&date_from=2026-12-01&date_to=2026-12-10', ['filter']],
            ['?date_from=2026-12-01', ['date_to']],
            ['?date_from=2026-12-20&date_to=2026-12-10', ['date_to']],
            [
                '?apps[]=unknown:1&types[]=Reels&statuses[]=script:1&division_ids[]=999999&editor_ids[]=999999',
                ['apps.0', 'types.0', 'statuses.0', 'division_ids.0', 'editor_ids.0'],
            ],
            [
                '?apps[]=app:1&apps[]=app:1&types[]=Video&types[]=Video&statuses[]=creative:1&statuses[]=creative:1'
                .'&division_ids[]='.$this->creative->id.'&division_ids[]='.$this->creative->id
                .'&editor_ids[]='.$this->crtEditor->id.'&editor_ids[]='.$this->crtEditor->id,
                ['apps.1', 'types.1', 'statuses.1', 'division_ids.1', 'editor_ids.1'],
            ],
            [
                '?apps=app:1&types=Video&statuses=creative:1&division_ids=1&editor_ids=1',
                ['apps', 'types', 'statuses', 'division_ids', 'editor_ids'],
            ],
        ];

        foreach ($filteredEndpoints as $endpoint) {
            foreach ($invalidCases as [$query, $expectedErrorKeys]) {
                $this->getJson($endpoint.$query)
                    ->assertUnprocessable()
                    ->assertJsonValidationErrors($expectedErrorKeys);
            }
        }

        $filterDefaults = $this->getJson(self::FILTERS_ENDPOINT)
            ->assertOk()
            ->json('data.defaults');

        $queries = [
            '',
            '?month=2026-11&apps[]=app:1&types[]=Video&statuses[]=creative:3&division_ids[]='.$this->creative->id.'&editor_ids[]='.$this->crtEditor->id,
            '?date_from=2026-12-01&date_to=2026-12-10&apps[]=app:1&apps[]=app:8&types[]=Video&types[]=Carousel',
        ];

        foreach ($queries as $query) {
            $worksheetFilter = $this->getJson(self::WORKSHEET_ENDPOINT.$query)
                ->assertOk()
                ->json('meta.filter');

            if ($query === '') {
                foreach ($filterDefaults as $key => $value) {
                    $this->assertSame($value, $worksheetFilter[$key]);
                }
            }

            foreach ([
                self::KPI_ENDPOINT,
                self::DEADLINES_ENDPOINT,
                self::PRODUCTION_QUEUE_ENDPOINT,
                self::EDITOR_CONTRIBUTION_ENDPOINT,
            ] as $dashboardEndpoint) {
                $dashboardFilter = $this->getJson($dashboardEndpoint.$query)
                    ->assertOk()
                    ->json('data.filter');

                $this->assertSame($worksheetFilter, $dashboardFilter);
            }
        }
    }

    public function test_content_based_dimensions_and_repository_base_match_worksheet_across_filter_combinations(): void
    {
        $decVideoCrt = $this->insertContent([
            'title' => 'Desember Video Creative',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-12-05',
            'creative_status' => 'creative:1',
            'editor_account_id' => $this->crtEditor->id,
        ]);
        $decCarouselMkt = $this->insertContent([
            'title' => 'Desember Carousel Marketing',
            'app' => 'app:8',
            'type' => 'Carousel',
            'created_date' => '2026-12-06',
            'creative_status' => 'creative:3',
            'editor_account_id' => $this->mktStaff->id,
        ]);
        $decSingleInactiveCrt = $this->insertContent([
            'title' => 'Desember Singlepost Inactive Creative',
            'app' => 'app:1',
            'type' => 'Singlepost',
            'created_date' => '2026-12-07',
            'creative_status' => 'creative:6',
            'editor_account_id' => $this->crtInactive->id,
        ]);
        $decVideoOps = $this->insertContent([
            'title' => 'Desember Video Ops',
            'app' => 'app:8',
            'type' => 'Video',
            'created_date' => '2026-12-08',
            'creative_status' => 'creative:4',
            'editor_account_id' => $this->opsAccount->id,
        ]);
        $decCarouselNullDiv = $this->insertContent([
            'title' => 'Desember Carousel Tanpa Divisi',
            'app' => 'app:1',
            'type' => 'Carousel',
            'created_date' => '2026-12-09',
            'creative_status' => 'creative:5',
            'editor_account_id' => $this->noDivisionAccount->id,
        ]);
        $decSingleUnassigned = $this->insertContent([
            'title' => 'Desember Singlepost Tanpa Editor',
            'app' => 'app:1',
            'type' => 'Singlepost',
            'created_date' => '2026-12-12',
            'creative_status' => 'creative:2',
            'editor_account_id' => null,
        ]);
        $decVideoTayang = $this->insertContent([
            'title' => 'Desember Video Tayang',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-12-15',
            'creative_status' => 'creative:7',
            'editor_account_id' => $this->crtEditor->id,
        ]);
        $novVideo = $this->insertContent([
            'title' => 'November Video',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-11-28',
            'creative_status' => 'creative:1',
            'editor_account_id' => $this->crtEditor->id,
        ]);
        $archivedDec = $this->insertContent([
            'title' => 'Arsip Desember',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-12-05',
            'creative_status' => 'creative:1',
            'editor_account_id' => $this->crtEditor->id,
            'archived' => true,
        ]);

        $this->actingAs($this->admin);
        $repository = app(CreativeDeskDashboardRepository::class);

        $scenarios = [
            ['', CreativeDeskDashboardFilter::currentMonth()],
            ['?month=2026-12', CreativeDeskDashboardFilter::month('2026-12')],
            [
                '?date_from=2026-12-05&date_to=2026-12-10',
                CreativeDeskDashboardFilter::dateRange(
                    CarbonImmutable::createFromFormat('!Y-m-d', '2026-12-05', CreativeDeskDashboardFilter::TIMEZONE),
                    CarbonImmutable::createFromFormat('!Y-m-d', '2026-12-10', CreativeDeskDashboardFilter::TIMEZONE),
                ),
            ],
            ['?month=2026-12&apps[]=app:1', CreativeDeskDashboardFilter::month('2026-12', apps: ['app:1'])],
            ['?month=2026-12&types[]=Video', CreativeDeskDashboardFilter::month('2026-12', types: ['Video'])],
            ['?month=2026-12&statuses[]=creative:6', CreativeDeskDashboardFilter::month('2026-12', statuses: ['creative:6'])],
            [
                '?month=2026-12&editor_ids[]='.$this->crtInactive->id,
                CreativeDeskDashboardFilter::month('2026-12', editorIds: [$this->crtInactive->id]),
            ],
            [
                '?month=2026-12&division_ids[]='.$this->creative->id,
                CreativeDeskDashboardFilter::month('2026-12', divisionIds: [$this->creative->id]),
            ],
            [
                '?month=2026-12&apps[]=app:1&types[]=Video&statuses[]=creative:1&editor_ids[]='.$this->crtEditor->id.'&division_ids[]='.$this->creative->id,
                CreativeDeskDashboardFilter::month(
                    '2026-12',
                    apps: ['app:1'],
                    types: ['Video'],
                    statuses: ['creative:1'],
                    divisionIds: [$this->creative->id],
                    editorIds: [$this->crtEditor->id],
                ),
            ],
            ['?month=2026-11', CreativeDeskDashboardFilter::month('2026-11')],
        ];

        foreach ($scenarios as [$query, $filter]) {
            $repoIds = $repository->contentsQuery($filter, dateColumn: 'created_date')
                ->orderByDesc('contents.created_date')
                ->orderByDesc('contents.id')
                ->pluck('contents.id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $worksheetIds = $this->worksheetContentIds($query);

            $this->assertSame($repoIds, $worksheetIds, "Mismatch on query: {$query}");
            $this->assertNotContains($archivedDec, $worksheetIds);
        }

        // Default list includes null-division, unassigned, and inactive accounts while keeping November excluded.
        $allDecIds = $this->worksheetContentIds('?month=2026-12');
        $this->assertContains($decCarouselNullDiv, $allDecIds);
        $this->assertContains($decSingleUnassigned, $allDecIds);
        $this->assertContains($decSingleInactiveCrt, $allDecIds);
        $this->assertContains($decVideoOps, $allDecIds);
        $this->assertContains($decVideoTayang, $allDecIds);
        $this->assertContains($decCarouselMkt, $allDecIds);
        $this->assertNotContains($novVideo, $allDecIds);

        // Inactive Editor remains queryable by editor_ids[] and division_ids[].
        $this->assertSame([$decSingleInactiveCrt], $this->worksheetContentIds('?month=2026-12&editor_ids[]='.$this->crtInactive->id));

        // Filtering by division excludes both null-division and unassigned-editor contents.
        $crtIds = $this->worksheetContentIds('?month=2026-12&division_ids[]='.$this->creative->id);
        $this->assertEqualsCanonicalizing([$decVideoCrt, $decSingleInactiveCrt, $decVideoTayang], $crtIds);
        $this->assertNotContains($decCarouselNullDiv, $crtIds);
        $this->assertNotContains($decSingleUnassigned, $crtIds);
    }

    public function test_kpi_target_rules_follow_sav5_and_content_realization_consistency_with_worksheet(): void
    {
        // Part A: SAV-5 target states (unavailable all-NULL calendar_plans and zero kpis target) without comparing target to Worksheet count.
        $this->insertCalendarPlan(['app' => 'app:1', 'type' => 'Video', 'date' => '2026-10-05', 'amount' => null]);
        $this->insertCalendarPlan(['app' => 'app:1', 'type' => 'Video', 'date' => '2026-10-06', 'amount' => null]);
        $this->insertKpi(['user_id' => $this->crtEditor->id, 'kpi_type' => 'creative', 'app' => 'app:1', 'type' => 'Video', 'work_date' => '2026-10-05', 'amount' => 0]);

        $this->insertContent([
            'title' => 'Oktober Selesai',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-10-10',
            'script_status' => 'script:2',
            'creative_status' => 'creative:6',
            'editor_account_id' => $this->crtEditor->id,
            'creative_done_at' => '2026-10-12 14:00:00',
        ]);

        $this->actingAs($this->admin);

        $octKpi = $this->getJson(self::KPI_ENDPOINT.'?month=2026-10&apps[]=app:1&types[]=Video')
            ->assertOk()
            ->json('data');

        $this->assertSame([
            'target' => null,
            'target_status' => 'unavailable',
            'realization' => 1,
            'achievement' => null,
            'difference' => null,
            'remaining' => null,
        ], $octKpi['calendar']);

        $this->assertCount(1, $octKpi['individual']);
        $this->assertSame(0, $octKpi['individual'][0]['target']);
        $this->assertSame('zero', $octKpi['individual'][0]['target_status']);
        $this->assertSame(1, $octKpi['individual'][0]['realization']);
        $this->assertNull($octKpi['individual'][0]['achievement']);
        $this->assertSame(1, $octKpi['individual'][0]['difference']);
        $this->assertSame(0, $octKpi['individual'][0]['remaining']);

        // Part B: December dataset checking realization consistency and F-01 / F-02 discrepancies.
        $this->insertCalendarPlan(['app' => 'app:1', 'type' => 'Video', 'date' => '2026-12-05', 'amount' => 6]);
        $this->insertCalendarPlan(['app' => 'app:1', 'type' => 'Video', 'date' => '2026-12-06', 'amount' => 4]);
        $this->insertKpi(['user_id' => $this->mktStaff->id, 'kpi_type' => 'marketing', 'app' => 'app:1', 'type' => 'Video', 'work_date' => '2026-12-05', 'amount' => 4]);
        $this->insertKpi(['user_id' => $this->crtEditor->id, 'kpi_type' => 'creative', 'app' => 'app:1', 'type' => 'Video', 'work_date' => '2026-12-05', 'amount' => 3]);
        $this->insertKpi(['user_id' => $this->crtEditor->id, 'kpi_type' => 'creative', 'app' => 'app:1', 'type' => 'Carousel', 'work_date' => '2026-12-07', 'amount' => 2]);

        // 1. Same-period Video: Ready + Upload.
        $this->insertContent([
            'title' => 'Des Video Ready Done',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-12-05',
            'script_status' => 'script:2',
            'creative_status' => 'creative:6',
            'marketing_user_id' => $this->mktStaff->id,
            'editor_account_id' => $this->crtEditor->id,
            'script_ready_at' => '2026-12-05 11:00:00',
            'creative_done_at' => '2026-12-05 16:00:00',
        ]);
        // 2. Same-period Video: Draft + Skrip.
        $this->insertContent([
            'title' => 'Des Video Draft',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-12-06',
            'script_status' => 'script:1',
            'creative_status' => 'creative:1',
            'marketing_user_id' => $this->mktStaff->id,
            'editor_account_id' => $this->crtEditor->id,
        ]);
        // 3. Same-period Carousel: Ready + Tayang (used for aligned individual creative check).
        $this->insertContent([
            'title' => 'Des Carousel Ready Tayang',
            'app' => 'app:1',
            'type' => 'Carousel',
            'created_date' => '2026-12-07',
            'script_status' => 'script:2',
            'creative_status' => 'creative:7',
            'marketing_user_id' => $this->mktStaff->id,
            'editor_account_id' => $this->crtEditor->id,
            'script_ready_at' => '2026-12-07 09:00:00',
            'creative_done_at' => '2026-12-07 15:00:00',
        ]);
        // 4. Cross-period Video: created in Nov, script ready & editing done in Dec.
        $this->insertContent([
            'title' => 'Nov Video Selesai Des',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-11-28',
            'script_status' => 'script:2',
            'creative_status' => 'creative:6',
            'marketing_user_id' => $this->mktStaff->id,
            'editor_account_id' => $this->crtEditor->id,
            'script_ready_at' => '2026-12-02 10:00:00',
            'creative_done_at' => '2026-12-03 14:00:00',
        ]);

        // Calendar realization aligns with Ready-script Worksheet subset when only period, apps[], and types[] are set.
        $decVideoKpi = $this->getJson(self::KPI_ENDPOINT.'?month=2026-12&apps[]=app:1&types[]=Video')
            ->assertOk()
            ->json('data');
        $decVideoWorksheet = $this->fetchWorksheetContents('?month=2026-12&apps[]=app:1&types[]=Video');

        $worksheetReadyCount = collect($decVideoWorksheet)
            ->filter(fn (array $row) => ($row['script_status_option']['semantic'] ?? null) === 'Ready')
            ->count();

        $this->assertSame(10, $decVideoKpi['calendar']['target']);
        $this->assertSame(1, $decVideoKpi['calendar']['realization']);
        $this->assertSame($worksheetReadyCount, $decVideoKpi['calendar']['realization']);
        $this->assertCount(2, $decVideoWorksheet);

        // Finding F-01: KPI calendar ignores statuses[], editor_ids[], division_ids[] while Worksheet applies them.
        $narrowQuery = '?month=2026-12&apps[]=app:1&types[]=Video&statuses[]=creative:1&editor_ids[]='.$this->crtEditorSecond->id;
        $narrowKpi = $this->getJson(self::KPI_ENDPOINT.$narrowQuery)->assertOk()->json('data');
        $narrowWorksheet = $this->fetchWorksheetContents($narrowQuery);
        $this->assertSame(1, $narrowKpi['calendar']['realization']);
        $this->assertCount(0, $narrowWorksheet);

        // Aligned same-period individual creative realization matches Worksheet creative_done_at subset.
        $carouselQuery = '?month=2026-12&apps[]=app:1&types[]=Carousel&editor_ids[]='.$this->crtEditor->id;
        $carouselKpi = $this->getJson(self::KPI_ENDPOINT.$carouselQuery)->assertOk()->json('data');
        $carouselWorksheet = $this->fetchWorksheetContents($carouselQuery);
        $worksheetCarouselDoneCount = collect($carouselWorksheet)
            ->filter(fn (array $row) => $row['creative_done_at'] !== null)
            ->count();

        $this->assertCount(1, $carouselKpi['individual']);
        $this->assertSame(1, $carouselKpi['individual'][0]['realization']);
        $this->assertSame($worksheetCarouselDoneCount, $carouselKpi['individual'][0]['realization']);

        // Finding F-02: Cross-period completion (Nov created, Dec creative_done_at) enters Dec KPI creative but not Dec Worksheet;
        // and marketing realization follows marketing_user_id + script_ready_at while Worksheet editor_ids[] follows editor_account_id.
        $videoEditorKpi = $this->getJson(self::KPI_ENDPOINT.'?month=2026-12&apps[]=app:1&types[]=Video&editor_ids[]='.$this->crtEditor->id)
            ->assertOk()
            ->json('data');
        $this->assertSame(2, $videoEditorKpi['individual'][0]['realization']);
        $this->assertCount(2, $decVideoWorksheet); // items 1 & 2 only (excludes Nov item 4; includes incomplete item 2).

        $mktKpi = $this->getJson(self::KPI_ENDPOINT.'?month=2026-12&apps[]=app:1&types[]=Video&editor_ids[]='.$this->mktStaff->id)
            ->assertOk()
            ->json('data');
        $mktWorksheet = $this->fetchWorksheetContents('?month=2026-12&apps[]=app:1&types[]=Video&editor_ids[]='.$this->mktStaff->id);
        $this->assertSame('marketing', $mktKpi['individual'][0]['kpi_type']);
        $this->assertSame(2, $mktKpi['individual'][0]['realization']);
        $this->assertCount(0, $mktWorksheet);
    }

    public function test_deadline_categories_consistency_and_cross_period_gaps_with_worksheet(): void
    {
        // Today is pinned at 2026-12-10 10:00:00 Asia/Jakarta.
        $samePeriodUpcoming1 = $this->insertContent([
            'title' => 'Upcoming H+1',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-12-02',
            'upload_date' => '2026-12-11',
            'creative_status' => 'creative:2',
            'editor_account_id' => $this->crtEditor->id,
        ]);
        $samePeriodUpcoming3 = $this->insertContent([
            'title' => 'Upcoming H+3',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-12-03',
            'upload_date' => '2026-12-13',
            'creative_status' => 'creative:2',
            'editor_account_id' => $this->crtEditor->id,
        ]);
        $samePeriodDueToday = $this->insertContent([
            'title' => 'Due Today Des',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-12-04',
            'upload_date' => '2026-12-10',
            'creative_status' => 'creative:3',
            'editor_account_id' => $this->crtEditor->id,
        ]);
        $samePeriodOverdueTrend = $this->insertContent([
            'title' => 'Overdue Trend Des',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-12-01',
            'upload_date' => '2026-12-05',
            'creative_status' => 'creative:4',
            'priority' => 'priority:2',
            'editor_account_id' => $this->crtEditor->id,
        ]);
        $samePeriodOverdueUrgentInactive = $this->insertContent([
            'title' => 'Overdue Urgent Eks Editor',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-12-01',
            'upload_date' => '2026-12-08',
            'creative_status' => 'creative:5',
            'priority' => 'priority:3',
            'editor_account_id' => $this->crtInactive->id,
        ]);
        $publishedUpcoming = $this->insertContent([
            'title' => 'Upcoming Sudah Tayang',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-12-04',
            'upload_date' => '2026-12-12',
            'creative_status' => 'creative:7',
            'published_date' => '2026-12-09',
            'editor_account_id' => $this->crtEditor->id,
        ]);
        $farFuture = $this->insertContent([
            'title' => 'Deadline Jauh',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-12-05',
            'upload_date' => '2026-12-20',
            'creative_status' => 'creative:1',
            'editor_account_id' => $this->crtEditor->id,
        ]);
        $noDeadline = $this->insertContent([
            'title' => 'Tanpa Deadline',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-12-05',
            'upload_date' => null,
            'creative_status' => 'creative:1',
            'editor_account_id' => $this->crtEditor->id,
        ]);
        $this->insertContent([
            'title' => 'Arsip Due Today',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-12-05',
            'upload_date' => '2026-12-10',
            'creative_status' => 'creative:1',
            'editor_account_id' => $this->crtEditor->id,
            'archived' => true,
        ]);

        // Cross-period contents: created in Nov, backlog overdue (SAV-56) and Dec due today.
        $priorOverdueBacklog = $this->insertContent([
            'title' => 'Tunggakan Overdue November',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-11-20',
            'upload_date' => '2026-11-28',
            'creative_status' => 'creative:3',
            'editor_account_id' => $this->crtEditor->id,
        ]);
        $priorCreatedDecDueToday = $this->insertContent([
            'title' => 'Dibuat Nov Deadline Hari Ini',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-11-29',
            'upload_date' => '2026-12-10',
            'creative_status' => 'creative:3',
            'editor_account_id' => $this->crtEditor->id,
        ]);

        $this->actingAs($this->admin);
        $query = '?month=2026-12&apps[]=app:1&types[]=Video&division_ids[]='.$this->creative->id;

        $deadlineData = $this->getJson(self::DEADLINES_ENDPOINT.$query)->assertOk()->json('data');
        $categories = collect($deadlineData['categories'])->keyBy('key');

        $this->assertSame(2, $categories['upcoming']['count']);
        $this->assertSame('2026-12-11', $categories['upcoming']['deadline_from']);
        $this->assertSame('2026-12-13', $categories['upcoming']['deadline_to']);

        $this->assertSame(2, $categories['due_today']['count']);
        $this->assertSame('2026-12-10', $categories['due_today']['deadline_from']);
        $this->assertSame('2026-12-10', $categories['due_today']['deadline_to']);

        $this->assertSame(3, $categories['overdue']['count']);
        $this->assertNull($categories['overdue']['deadline_from']);
        $this->assertSame('2026-12-09', $categories['overdue']['deadline_to']);

        // Partition same-period unpublished Worksheet rows by deadline_from/deadline_to boundaries.
        $worksheetRows = collect($this->fetchWorksheetContents($query));
        $unpublishedWorksheet = $worksheetRows->filter(
            fn (array $row) => $row['published_date'] === null && $row['upload_date'] !== null,
        );

        $wsUpcomingIds = $unpublishedWorksheet
            ->filter(fn (array $row) => $row['upload_date'] >= $categories['upcoming']['deadline_from']
                && $row['upload_date'] <= $categories['upcoming']['deadline_to'])
            ->pluck('id')
            ->all();
        $wsDueTodayIds = $unpublishedWorksheet
            ->filter(fn (array $row) => $row['upload_date'] >= $categories['due_today']['deadline_from']
                && $row['upload_date'] <= $categories['due_today']['deadline_to'])
            ->pluck('id')
            ->all();
        $wsOverdueIds = $unpublishedWorksheet
            ->filter(fn (array $row) => $row['upload_date'] <= $categories['overdue']['deadline_to'])
            ->pluck('id')
            ->all();

        $this->assertEqualsCanonicalizing([$samePeriodUpcoming1, $samePeriodUpcoming3], $wsUpcomingIds);
        $this->assertCount($categories['upcoming']['count'], $wsUpcomingIds);

        $this->assertEqualsCanonicalizing([$samePeriodDueToday], $wsDueTodayIds);
        $this->assertEqualsCanonicalizing([$samePeriodOverdueTrend, $samePeriodOverdueUrgentInactive], $wsOverdueIds);

        // Finding F-03: Worksheet month=2026-12 omits Nov-created deadlines/backlog and retains published/far-future/null items.
        $worksheetIds = $worksheetRows->pluck('id')->all();
        $this->assertNotContains($priorOverdueBacklog, $worksheetIds);
        $this->assertNotContains($priorCreatedDecDueToday, $worksheetIds);
        $this->assertContains($publishedUpcoming, $worksheetIds);
        $this->assertContains($farFuture, $worksheetIds);
        $this->assertContains($noDeadline, $worksheetIds);
    }

    public function test_production_queue_stage_classification_consistency_and_gaps_with_worksheet(): void
    {
        DB::table('options')->insert([
            'id' => 'creative:99',
            'key' => 'creative',
            'label' => 'Stage Eksperimen',
            'semantic' => 'UnmappedStage',
            'sort' => 99,
            'archived' => false,
            'category' => 'Stage Eksperimen',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Clean same-period unpublished dataset on app:8 to verify exact 1:1 SAV-55 stage mapping.
        $this->insertContent([
            'title' => 'Stage Skrip Tanpa Deadline dan Editor',
            'app' => 'app:8',
            'type' => 'Video',
            'created_date' => '2026-12-01',
            'upload_date' => null,
            'creative_status' => 'creative:1',
            'editor_account_id' => null,
        ]);
        $this->insertContent([
            'title' => 'Stage Syuting',
            'app' => 'app:8',
            'type' => 'Video',
            'created_date' => '2026-12-02',
            'upload_date' => '2026-12-12',
            'creative_status' => 'creative:2',
            'editor_account_id' => $this->crtEditor->id,
        ]);
        $inactiveEditingId = $this->insertContent([
            'title' => 'Stage Editing Inactive Editor',
            'app' => 'app:8',
            'type' => 'Video',
            'created_date' => '2026-12-03',
            'upload_date' => '2026-12-13',
            'creative_status' => 'creative:3',
            'editor_account_id' => $this->crtInactive->id,
        ]);
        $this->insertContent([
            'title' => 'Stage QC',
            'app' => 'app:8',
            'type' => 'Carousel',
            'created_date' => '2026-12-04',
            'upload_date' => '2026-12-14',
            'creative_status' => 'creative:4',
            'editor_account_id' => $this->crtEditor->id,
        ]);
        $this->insertContent([
            'title' => 'Stage Revisi',
            'app' => 'app:8',
            'type' => 'Singlepost',
            'created_date' => '2026-12-05',
            'upload_date' => '2026-12-15',
            'creative_status' => 'creative:5',
            'editor_account_id' => $this->mktStaff->id,
        ]);
        $this->insertContent([
            'title' => 'Stage Upload Null Division',
            'app' => 'app:8',
            'type' => 'Video',
            'created_date' => '2026-12-06',
            'upload_date' => '2026-12-16',
            'creative_status' => 'creative:6',
            'editor_account_id' => $this->noDivisionAccount->id,
        ]);
        $tayangId = $this->insertContent([
            'title' => 'Stage Tayang Belum Isi Published Date',
            'app' => 'app:8',
            'type' => 'Video',
            'created_date' => '2026-12-07',
            'upload_date' => '2026-12-17',
            'creative_status' => 'creative:7',
            'published_date' => null,
            'editor_account_id' => $this->crtEditor->id,
        ]);
        $this->insertContent([
            'title' => 'Stage Tidak Terpetakan',
            'app' => 'app:8',
            'type' => 'Video',
            'created_date' => '2026-12-08',
            'upload_date' => '2026-12-18',
            'creative_status' => 'creative:99',
            'editor_account_id' => $this->crtEditor->id,
        ]);

        // Cross-period & published slice on app:1 to assert Finding F-04.
        $novCreatedDecDeadline = $this->insertContent([
            'title' => 'Dibuat Nov Deadline Des',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-11-25',
            'upload_date' => '2026-12-08',
            'creative_status' => 'creative:2',
            'editor_account_id' => $this->crtEditor->id,
        ]);
        $decCreatedJanDeadline = $this->insertContent([
            'title' => 'Dibuat Des Deadline Jan',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-12-08',
            'upload_date' => '2027-01-05',
            'creative_status' => 'creative:2',
            'editor_account_id' => $this->crtEditor->id,
        ]);
        $publishedUpload = $this->insertContent([
            'title' => 'Upload Sudah Tayang',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-12-04',
            'upload_date' => '2026-12-10',
            'creative_status' => 'creative:6',
            'published_date' => '2026-12-06',
            'editor_account_id' => $this->crtEditor->id,
        ]);

        $this->actingAs($this->admin);

        $queue = $this->getJson(self::PRODUCTION_QUEUE_ENDPOINT.'?month=2026-12&apps[]=app:8')
            ->assertOk()
            ->json('data');

        $groups = collect($queue['groups'])->keyBy('key');

        $this->assertSame(6, $queue['mapped_total']);
        $this->assertSame(1, $queue['unmapped_count']);
        $this->assertSame(7, $queue['total']);

        $this->assertSame($groups['script']['count'], count($this->worksheetContentIds('?month=2026-12&apps[]=app:8&statuses[]=creative:1')));
        $this->assertSame($groups['editing']['count'], count($this->worksheetContentIds('?month=2026-12&apps[]=app:8&statuses[]=creative:2&statuses[]=creative:3')));
        $this->assertSame($groups['qc']['count'], count($this->worksheetContentIds('?month=2026-12&apps[]=app:8&statuses[]=creative:4')));
        $this->assertSame($groups['revision']['count'], count($this->worksheetContentIds('?month=2026-12&apps[]=app:8&statuses[]=creative:5')));
        $this->assertSame($groups['upload']['count'], count($this->worksheetContentIds('?month=2026-12&apps[]=app:8&statuses[]=creative:6')));

        $mappedQuery = '?month=2026-12&apps[]=app:8&statuses[]=creative:1&statuses[]=creative:2&statuses[]=creative:3'
            .'&statuses[]=creative:4&statuses[]=creative:5&statuses[]=creative:6';
        $this->assertSame($queue['mapped_total'], count($this->worksheetContentIds($mappedQuery)));
        $this->assertSame($queue['unmapped_count'], count($this->worksheetContentIds('?month=2026-12&apps[]=app:8&statuses[]=creative:99')));

        // Tayang (creative:7) is excluded from queue totals even when published_date is null, yet still visible on Worksheet.
        $this->assertSame([$tayangId], $this->worksheetContentIds('?month=2026-12&apps[]=app:8&statuses[]=creative:7'));

        // Combined dimension filter consistency on inactive Editor.
        $inactiveFilterQuery = '?month=2026-12&apps[]=app:8&types[]=Video&division_ids[]='.$this->creative->id.'&editor_ids[]='.$this->crtInactive->id;
        $inactiveQueue = $this->getJson(self::PRODUCTION_QUEUE_ENDPOINT.$inactiveFilterQuery)->assertOk()->json('data');
        $this->assertSame(1, $inactiveQueue['groups'][1]['count']); // editing
        $this->assertSame([$inactiveEditingId], $this->worksheetContentIds($inactiveFilterQuery.'&statuses[]=creative:2&statuses[]=creative:3'));

        // Finding F-04: Cross-period upload_date vs created_date and published content visibility.
        $app1Queue = $this->getJson(self::PRODUCTION_QUEUE_ENDPOINT.'?month=2026-12&apps[]=app:1')->assertOk()->json('data');
        $app1Groups = collect($app1Queue['groups'])->keyBy('key');
        $this->assertSame(1, $app1Groups['editing']['count']); // only novCreatedDecDeadline
        $this->assertSame(0, $app1Groups['upload']['count']);  // publishedUpload is excluded

        $app1WorksheetEditingIds = $this->worksheetContentIds('?month=2026-12&apps[]=app:1&statuses[]=creative:2&statuses[]=creative:3');
        $this->assertSame([$decCreatedJanDeadline], $app1WorksheetEditingIds);
        $this->assertNotContains($novCreatedDecDeadline, $app1WorksheetEditingIds);

        $app1WorksheetUploadIds = $this->worksheetContentIds('?month=2026-12&apps[]=app:1&statuses[]=creative:6');
        $this->assertSame([$publishedUpload], $app1WorksheetUploadIds);
    }

    public function test_editor_contribution_assigned_and_completed_consistency_and_historical_gaps_with_worksheet(): void
    {
        // Aligned same-period non-reassigned slice (apps[]=app:8).
        $cA1 = $this->insertContent([
            'title' => 'A1 Dimas Selesai',
            'app' => 'app:8',
            'created_date' => '2026-12-01',
            'creative_status' => 'creative:6',
            'editor_account_id' => $this->crtEditor->id,
            'creative_done_at' => '2026-12-04 14:00:00',
        ]);
        $this->insertEditorEvent($cA1, null, (string) $this->crtEditor->id, '2026-12-02 09:00:00');

        $cA2 = $this->insertContent([
            'title' => 'A2 Dimas Belum Selesai',
            'app' => 'app:8',
            'created_date' => '2026-12-05',
            'creative_status' => 'creative:3',
            'editor_account_id' => $this->crtEditor->id,
            'creative_done_at' => null,
        ]);
        $this->insertEditorEvent($cA2, null, (string) $this->crtEditor->id, '2026-12-05 10:00:00');

        $cB1 = $this->insertContent([
            'title' => 'B1 Sinta Inactive Selesai',
            'app' => 'app:8',
            'created_date' => '2026-12-03',
            'creative_status' => 'creative:7',
            'editor_account_id' => $this->crtInactive->id,
            'creative_done_at' => '2026-12-06 16:00:00',
        ]);
        $this->insertEditorEvent($cB1, null, (string) $this->crtInactive->id, '2026-12-03 11:00:00');

        $cC1 = $this->insertContent([
            'title' => 'C1 Ayu Marketing Proses',
            'app' => 'app:8',
            'created_date' => '2026-12-04',
            'creative_status' => 'creative:2',
            'editor_account_id' => $this->mktStaff->id,
            'creative_done_at' => null,
        ]);
        $this->insertEditorEvent($cC1, null, (string) $this->mktStaff->id, '2026-12-04 09:00:00');

        $cD1 = $this->insertContent([
            'title' => 'D1 Tono Tanpa Divisi Selesai',
            'app' => 'app:8',
            'created_date' => '2026-12-04',
            'creative_status' => 'creative:6',
            'editor_account_id' => $this->noDivisionAccount->id,
            'creative_done_at' => '2026-12-08 15:00:00',
        ]);
        $this->insertEditorEvent($cD1, null, (string) $this->noDivisionAccount->id, '2026-12-04 12:00:00');

        $this->actingAs($this->admin);

        $contrib = $this->getJson(self::EDITOR_CONTRIBUTION_ENDPOINT.'?month=2026-12&apps[]=app:8')
            ->assertOk()
            ->json('data');

        $itemsByAccount = collect($contrib['items'])->keyBy('account_id');
        $this->assertSame(2, $itemsByAccount[$this->crtEditor->id]['assigned_count']);
        $this->assertSame(1, $itemsByAccount[$this->crtEditor->id]['completed_count']);
        $this->assertSame(1, $itemsByAccount[$this->crtInactive->id]['assigned_count']);
        $this->assertSame(1, $itemsByAccount[$this->crtInactive->id]['completed_count']);
        $this->assertSame(1, $itemsByAccount[$this->mktStaff->id]['assigned_count']);
        $this->assertSame(0, $itemsByAccount[$this->mktStaff->id]['completed_count']);
        $this->assertSame(1, $itemsByAccount[$this->noDivisionAccount->id]['assigned_count']);
        $this->assertSame(1, $itemsByAccount[$this->noDivisionAccount->id]['completed_count']);
        $this->assertNull($itemsByAccount[$this->noDivisionAccount->id]['division_id']);

        foreach ([$this->crtEditor->id, $this->crtInactive->id, $this->mktStaff->id, $this->noDivisionAccount->id] as $editorId) {
            $wsRows = $this->fetchWorksheetContents("?month=2026-12&apps[]=app:8&editor_ids[]={$editorId}");
            $wsCompletedCount = collect($wsRows)->filter(fn (array $row) => $row['creative_done_at'] !== null)->count();

            $this->assertCount($itemsByAccount[$editorId]['assigned_count'], $wsRows);
            $this->assertSame($itemsByAccount[$editorId]['completed_count'], $wsCompletedCount);
        }

        // Division rollups match Worksheet division_ids[] in aligned non-reassigned slice; null division is excluded by division_ids[].
        $divisionsById = collect($contrib['divisions'])->keyBy('division_id');
        $crtWsRows = $this->fetchWorksheetContents('?month=2026-12&apps[]=app:8&division_ids[]='.$this->creative->id);
        $this->assertSame(3, $divisionsById[$this->creative->id]['assigned_count']);
        $this->assertSame(2, $divisionsById[$this->creative->id]['completed_count']);
        $this->assertCount(3, $crtWsRows);
        $this->assertSame(2, collect($crtWsRows)->filter(fn (array $row) => $row['creative_done_at'] !== null)->count());
        $this->assertNotContains($cD1, array_column($crtWsRows, 'id'));

        $crtContribFiltered = $this->getJson(self::EDITOR_CONTRIBUTION_ENDPOINT.'?month=2026-12&apps[]=app:8&division_ids[]='.$this->creative->id)
            ->assertOk()
            ->json('data');
        $this->assertFalse(collect($crtContribFiltered['items'])->pluck('account_id')->contains($this->noDivisionAccount->id));

        // Finding F-05 (Part 1): Reassignment diverges between historical Dashboard attribution and current Worksheet editor_account_id.
        $reassigned = $this->insertContent([
            'title' => 'Reassigned Setelah Selesai',
            'app' => 'app:1',
            'created_date' => '2026-12-01',
            'creative_status' => 'creative:6',
            'editor_account_id' => $this->crtEditorSecond->id,
            'creative_done_at' => '2026-12-04 10:00:00',
        ]);
        $this->insertEditorEvent($reassigned, null, (string) $this->crtEditor->id, '2026-12-02 09:00:00');
        $this->insertEditorEvent($reassigned, (string) $this->crtEditor->id, (string) $this->crtEditorSecond->id, '2026-12-06 11:00:00');

        $reassignedContrib = collect(
            $this->getJson(self::EDITOR_CONTRIBUTION_ENDPOINT.'?month=2026-12&apps[]=app:1')
                ->assertOk()
                ->json('data.items'),
        )->keyBy('account_id');

        $this->assertSame(1, $reassignedContrib[$this->crtEditor->id]['assigned_count']);
        $this->assertSame(1, $reassignedContrib[$this->crtEditor->id]['completed_count']);
        $this->assertSame(1, $reassignedContrib[$this->crtEditorSecond->id]['assigned_count']);
        $this->assertSame(0, $reassignedContrib[$this->crtEditorSecond->id]['completed_count']);

        $this->assertSame([], $this->worksheetContentIds('?month=2026-12&apps[]=app:1&editor_ids[]='.$this->crtEditor->id));
        $this->assertSame([$reassigned], $this->worksheetContentIds('?month=2026-12&apps[]=app:1&editor_ids[]='.$this->crtEditorSecond->id));

        // Finding F-05 (Part 2): Missing history / missing creative_done_at / cross-period events.
        $missingHistory = $this->insertContent([
            'title' => 'Tanpa Histori dan Tanpa Timestamp',
            'app' => 'app:2',
            'created_date' => '2026-12-03',
            'creative_status' => 'creative:6',
            'editor_account_id' => $this->crtEditor->id,
            'creative_done_at' => null,
        ]);
        $crossPeriod = $this->insertContent([
            'title' => 'Dibuat Nov Ditugaskan dan Selesai Des',
            'app' => 'app:2',
            'created_date' => '2026-11-28',
            'creative_status' => 'creative:6',
            'editor_account_id' => $this->crtEditor->id,
            'creative_done_at' => '2026-12-05 14:00:00',
        ]);
        $this->insertEditorEvent($crossPeriod, null, (string) $this->crtEditor->id, '2026-12-02 09:00:00');

        $gapContrib = $this->getJson(self::EDITOR_CONTRIBUTION_ENDPOINT.'?month=2026-12&apps[]=app:2')
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $gapContrib['items'][0]['assigned_count']);
        $this->assertSame(1, $gapContrib['items'][0]['completed_count']);
        $this->assertSame(1, $gapContrib['data_limitations']['contents_without_assignment_history_count']);
        $this->assertSame(1, $gapContrib['data_limitations']['completed_without_timestamp_count']);

        $gapWorksheetIds = $this->worksheetContentIds('?month=2026-12&apps[]=app:2&editor_ids[]='.$this->crtEditor->id);
        $this->assertSame([$missingHistory], $gapWorksheetIds);
        $this->assertNotContains($crossPeriod, $gapWorksheetIds);
    }

    public function test_wib_timezone_midnight_boundary_and_inclusive_period_edges_match_across_dashboard_and_worksheet(): void
    {
        // 2026-11-30 18:00:00 UTC equals 2026-12-01 01:00:00 Asia/Jakarta.
        $this->travelTo(CarbonImmutable::create(2026, 11, 30, 18, 0, 0, 'UTC'));
        $this->actingAs($this->admin);

        $defaults = $this->getJson(self::FILTERS_ENDPOINT)->assertOk()->json('data.defaults');
        $this->assertSame('2026-12', $defaults['month']);
        $this->assertSame('2026-12-01', $defaults['date_from']);
        $this->assertSame('2026-12-31', $defaults['date_to']);
        $this->assertSame('Asia/Jakarta', $defaults['timezone']);

        $this->getJson(self::DEADLINES_ENDPOINT)
            ->assertOk()
            ->assertJsonPath('data.today', '2026-12-01')
            ->assertJsonPath('data.filter.month', '2026-12');

        foreach ([
            self::KPI_ENDPOINT,
            self::PRODUCTION_QUEUE_ENDPOINT,
            self::EDITOR_CONTRIBUTION_ENDPOINT,
        ] as $endpoint) {
            $this->getJson($endpoint)
                ->assertOk()
                ->assertJsonPath('data.filter.month', '2026-12')
                ->assertJsonPath('data.filter.date_from', '2026-12-01')
                ->assertJsonPath('data.filter.date_to', '2026-12-31');
        }

        $this->getJson(self::WORKSHEET_ENDPOINT)
            ->assertOk()
            ->assertJsonPath('meta.filter.month', '2026-12')
            ->assertJsonPath('meta.filter.date_from', '2026-12-01')
            ->assertJsonPath('meta.filter.date_to', '2026-12-31');

        // Pin to 2026-12-08 10:00:00 WIB to verify exact inclusive edges for date_from=2026-12-01&date_to=2026-12-10.
        $this->travelTo(CarbonImmutable::create(2026, 12, 8, 10, 0, 0, 'Asia/Jakarta'));

        $this->insertCalendarPlan(['app' => 'app:1', 'type' => 'Video', 'date' => '2026-11-30', 'amount' => 10]);
        $this->insertCalendarPlan(['app' => 'app:1', 'type' => 'Video', 'date' => '2026-12-01', 'amount' => 3]);
        $this->insertCalendarPlan(['app' => 'app:1', 'type' => 'Video', 'date' => '2026-12-10', 'amount' => 7]);
        $this->insertCalendarPlan(['app' => 'app:1', 'type' => 'Video', 'date' => '2026-12-11', 'amount' => 10]);

        $this->insertKpi(['user_id' => $this->mktStaff->id, 'kpi_type' => 'marketing', 'app' => 'app:1', 'type' => 'Video', 'work_date' => '2026-11-30', 'amount' => 9]);
        $this->insertKpi(['user_id' => $this->mktStaff->id, 'kpi_type' => 'marketing', 'app' => 'app:1', 'type' => 'Video', 'work_date' => '2026-12-01', 'amount' => 2]);
        $this->insertKpi(['user_id' => $this->crtEditor->id, 'kpi_type' => 'creative', 'app' => 'app:1', 'type' => 'Video', 'work_date' => '2026-12-10', 'amount' => 4]);
        $this->insertKpi(['user_id' => $this->crtEditor->id, 'kpi_type' => 'creative', 'app' => 'app:1', 'type' => 'Video', 'work_date' => '2026-12-11', 'amount' => 9]);

        $beforeId = $this->insertContent([
            'title' => 'Edge Sebelum 2026-11-30 23:59:59',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-11-30',
            'upload_date' => '2026-11-30',
            'script_status' => 'script:2',
            'creative_status' => 'creative:6',
            'marketing_user_id' => $this->mktStaff->id,
            'editor_account_id' => $this->crtEditor->id,
            'script_ready_at' => '2026-11-30 23:59:59',
            'creative_done_at' => '2026-11-30 23:59:59',
        ]);
        $this->insertEditorEvent($beforeId, null, (string) $this->crtEditor->id, '2026-11-30 23:59:59');

        $startId = $this->insertContent([
            'title' => 'Edge Awal 2026-12-01 00:00:00',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-12-01',
            'upload_date' => '2026-12-01',
            'script_status' => 'script:2',
            'creative_status' => 'creative:6',
            'marketing_user_id' => $this->mktStaff->id,
            'editor_account_id' => $this->crtEditor->id,
            'script_ready_at' => '2026-12-01 00:00:00',
            'creative_done_at' => '2026-12-01 00:00:00',
        ]);
        $this->insertEditorEvent($startId, null, (string) $this->crtEditor->id, '2026-12-01 00:00:00');

        $endId = $this->insertContent([
            'title' => 'Edge Akhir 2026-12-10 23:59:59',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-12-10',
            'upload_date' => '2026-12-10',
            'script_status' => 'script:2',
            'creative_status' => 'creative:6',
            'marketing_user_id' => $this->mktStaff->id,
            'editor_account_id' => $this->crtEditor->id,
            'script_ready_at' => '2026-12-10 23:59:59',
            'creative_done_at' => '2026-12-10 23:59:59',
        ]);
        $this->insertEditorEvent($endId, null, (string) $this->crtEditor->id, '2026-12-10 23:59:59');

        $afterId = $this->insertContent([
            'title' => 'Edge Sesudah 2026-12-11 00:00:00',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-12-11',
            'upload_date' => '2026-12-11',
            'script_status' => 'script:2',
            'creative_status' => 'creative:6',
            'marketing_user_id' => $this->mktStaff->id,
            'editor_account_id' => $this->crtEditor->id,
            'script_ready_at' => '2026-12-11 00:00:00',
            'creative_done_at' => '2026-12-11 00:00:00',
        ]);
        $this->insertEditorEvent($afterId, null, (string) $this->crtEditor->id, '2026-12-11 00:00:00');

        $rangeQuery = '?date_from=2026-12-01&date_to=2026-12-10&apps[]=app:1&types[]=Video';

        $worksheetIds = $this->worksheetContentIds($rangeQuery);
        $this->assertEqualsCanonicalizing([$startId, $endId], $worksheetIds);

        $kpi = $this->getJson(self::KPI_ENDPOINT.$rangeQuery)->assertOk()->json('data');
        $this->assertSame(10, $kpi['calendar']['target']);
        $this->assertSame(2, $kpi['calendar']['realization']);
        $kpiByKey = collect($kpi['individual'])->keyBy('kpi_type');
        $this->assertSame(2, $kpiByKey['marketing']['target']);
        $this->assertSame(2, $kpiByKey['marketing']['realization']);
        $this->assertSame(4, $kpiByKey['creative']['target']);
        $this->assertSame(2, $kpiByKey['creative']['realization']);

        $queue = $this->getJson(self::PRODUCTION_QUEUE_ENDPOINT.$rangeQuery)->assertOk()->json('data');
        $this->assertSame(2, $queue['total']);
        $this->assertSame(2, collect($queue['groups'])->keyBy('key')['upload']['count']);

        $contrib = $this->getJson(self::EDITOR_CONTRIBUTION_ENDPOINT.$rangeQuery)->assertOk()->json('data');
        $this->assertSame(2, $contrib['items'][0]['assigned_count']);
        $this->assertSame(2, $contrib['items'][0]['completed_count']);

        // At today=2026-12-08: 2026-12-10 is H+2 (upcoming), 2026-12-11 is excluded by date_to=2026-12-10,
        // and overdue keeps prior backlog (2026-11-30 + 2026-12-01).
        $deadlines = collect(
            $this->getJson(self::DEADLINES_ENDPOINT.$rangeQuery)->assertOk()->json('data.categories'),
        )->keyBy('key');
        $this->assertSame(1, $deadlines['upcoming']['count']);
        $this->assertSame(0, $deadlines['due_today']['count']);
        $this->assertSame(2, $deadlines['overdue']['count']);
    }

    public function test_zero_values_empty_dataset_and_unmapped_or_archived_options_handle_gracefully(): void
    {
        $this->actingAs($this->admin);

        // Empty period across Worksheet and every Dashboard endpoint.
        $emptyQuery = '?month=2026-08';
        $this->getJson(self::WORKSHEET_ENDPOINT.$emptyQuery)
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.total', 0);

        $this->getJson(self::KPI_ENDPOINT.$emptyQuery)
            ->assertOk()
            ->assertJsonPath('data.calendar.target', null)
            ->assertJsonPath('data.calendar.target_status', 'unavailable')
            ->assertJsonPath('data.calendar.realization', 0)
            ->assertJsonPath('data.individual', []);

        $this->getJson(self::DEADLINES_ENDPOINT.$emptyQuery)
            ->assertOk()
            ->assertJsonPath('data.categories.0.count', 0)
            ->assertJsonPath('data.categories.1.count', 0)
            ->assertJsonPath('data.categories.2.count', 0);

        $this->getJson(self::PRODUCTION_QUEUE_ENDPOINT.$emptyQuery)
            ->assertOk()
            ->assertJsonPath('data.total', 0)
            ->assertJsonPath('data.mapped_total', 0)
            ->assertJsonPath('data.unmapped_count', 0);

        $this->getJson(self::EDITOR_CONTRIBUTION_ENDPOINT.$emptyQuery)
            ->assertOk()
            ->assertJsonPath('data.is_empty', true)
            ->assertJsonPath('data.items', [])
            ->assertJsonPath('data.summary.assigned_total', 0)
            ->assertJsonPath('data.summary.completed_total', 0);

        // Archived options + unmapped creative semantic + invalid event account reference.
        DB::table('options')->insert([
            [
                'id' => 'app:archived',
                'key' => 'app',
                'label' => 'App Lama',
                'semantic' => '',
                'sort' => 98,
                'archived' => true,
                'category' => 'App Lama',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 'creative:archived',
                'key' => 'creative',
                'label' => 'Status Lama',
                'semantic' => 'LegacyUnknown',
                'sort' => 98,
                'archived' => true,
                'category' => 'Status Lama',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $filtersData = $this->getJson(self::FILTERS_ENDPOINT)->assertOk()->json('data');
        $this->assertNotContains('app:archived', array_column($filtersData['apps'], 'id'));
        $this->assertNotContains('creative:archived', array_column($filtersData['statuses'], 'id'));

        $historicalContentId = $this->insertContent([
            'title' => 'Konten Opsi Arsip Historis',
            'app' => 'app:archived',
            'type' => 'Video',
            'created_date' => '2026-12-05',
            'upload_date' => '2026-12-12',
            'script_status' => 'script:2',
            'creative_status' => 'creative:archived',
            'editor_account_id' => $this->noDivisionAccount->id,
        ]);
        $this->insertEditorEvent($historicalContentId, null, '999999', '2026-12-05 10:00:00');

        $archivedQuery = '?month=2026-12&apps[]=app:archived&statuses[]=creative:archived';
        $this->assertSame([$historicalContentId], $this->worksheetContentIds($archivedQuery));

        $this->getJson(self::KPI_ENDPOINT.$archivedQuery)
            ->assertOk()
            ->assertJsonPath('data.calendar.realization', 1);

        $this->getJson(self::DEADLINES_ENDPOINT.$archivedQuery)
            ->assertOk()
            ->assertJsonPath('data.categories.0.count', 1);

        $this->getJson(self::PRODUCTION_QUEUE_ENDPOINT.$archivedQuery)
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.mapped_total', 0)
            ->assertJsonPath('data.unmapped_count', 1);

        $this->getJson(self::EDITOR_CONTRIBUTION_ENDPOINT.$archivedQuery)
            ->assertOk()
            ->assertJsonPath('data.is_empty', true)
            ->assertJsonPath('data.data_limitations.has_limitations', true)
            ->assertJsonPath('data.data_limitations.invalid_assignment_event_count', 1)
            ->assertJsonPath('data.data_limitations.contents_without_assignment_history_count', 0);
    }

    public function test_no_duplicate_records_when_contents_have_multiple_events_kpis_and_calendar_plans(): void
    {
        $contentId = $this->insertContent([
            'title' => 'Konten Tunggal Multi Events',
            'app' => 'app:1',
            'type' => 'Video',
            'created_date' => '2026-12-05',
            'upload_date' => '2026-12-12',
            'script_status' => 'script:2',
            'creative_status' => 'creative:6',
            'marketing_user_id' => $this->mktStaff->id,
            'editor_account_id' => $this->crtEditor->id,
            'script_ready_at' => '2026-12-05 10:00:00',
            'creative_done_at' => '2026-12-06 16:00:00',
        ]);

        // 5 events on the same content (repeated assignment A -> B -> A, deadline change, status change).
        $this->insertEditorEvent($contentId, null, (string) $this->crtEditor->id, '2026-12-05 09:00:00');
        $this->insertEditorEvent($contentId, (string) $this->crtEditor->id, (string) $this->crtEditorSecond->id, '2026-12-05 11:00:00');
        $this->insertEditorEvent($contentId, (string) $this->crtEditorSecond->id, (string) $this->crtEditor->id, '2026-12-06 09:00:00');
        DB::table('events')->insert([
            [
                'content_id' => $contentId,
                'user_id' => $this->admin->id,
                'field' => 'upload_date',
                'from_value' => '2026-12-11',
                'to_value' => '2026-12-12',
                'reason' => 'Penyesuaian jadwal',
                'at' => '2026-12-06 10:00:00',
            ],
            [
                'content_id' => $contentId,
                'user_id' => $this->crtEditor->id,
                'field' => 'creative_status',
                'from_value' => 'creative:3',
                'to_value' => 'creative:6',
                'reason' => null,
                'at' => '2026-12-06 16:00:00',
            ],
        ]);

        // 3 kpis rows on the same (app, type, work_date) slot + 2 calendar_plans rows.
        $this->insertKpi(['user_id' => $this->mktStaff->id, 'kpi_type' => 'marketing', 'app' => 'app:1', 'type' => 'Video', 'work_date' => '2026-12-05', 'amount' => 4]);
        $this->insertKpi(['user_id' => $this->crtEditor->id, 'kpi_type' => 'creative', 'app' => 'app:1', 'type' => 'Video', 'work_date' => '2026-12-05', 'amount' => 5]);
        $this->insertKpi(['user_id' => $this->crtEditorSecond->id, 'kpi_type' => 'creative', 'app' => 'app:1', 'type' => 'Video', 'work_date' => '2026-12-05', 'amount' => 3]);

        $this->insertCalendarPlan(['app' => 'app:1', 'type' => 'Video', 'date' => '2026-12-05', 'amount' => 6]);
        $this->insertCalendarPlan(['app' => 'app:1', 'type' => 'Video', 'date' => '2026-12-06', 'amount' => 4]);

        $this->actingAs($this->admin);
        $query = '?month=2026-12&apps[]=app:1&types[]=Video';

        $worksheetResponse = $this->getJson(self::WORKSHEET_ENDPOINT.$query)->assertOk();
        $worksheetResponse->assertJsonPath('meta.total', 1);
        $this->assertSame([$contentId], array_column($worksheetResponse->json('data'), 'id'));

        $kpi = $this->getJson(self::KPI_ENDPOINT.$query)->assertOk()->json('data');
        $this->assertSame(10, $kpi['calendar']['target']);
        $this->assertSame(1, $kpi['calendar']['realization']);

        $individualByKey = collect($kpi['individual'])->keyBy(fn (array $row) => "{$row['account_id']}:{$row['kpi_type']}");
        $this->assertSame(1, $individualByKey["{$this->mktStaff->id}:marketing"]['realization']);
        $this->assertSame(1, $individualByKey["{$this->crtEditor->id}:creative"]['realization']);
        $this->assertSame(3, $individualByKey["{$this->crtEditorSecond->id}:creative"]['target']);
        $this->assertSame(0, $individualByKey["{$this->crtEditorSecond->id}:creative"]['realization']);

        $deadlines = collect($this->getJson(self::DEADLINES_ENDPOINT.$query)->assertOk()->json('data.categories'))->keyBy('key');
        $this->assertSame(1, $deadlines['upcoming']['count']);
        $this->assertSame(0, $deadlines['due_today']['count']);
        $this->assertSame(0, $deadlines['overdue']['count']);

        $queue = $this->getJson(self::PRODUCTION_QUEUE_ENDPOINT.$query)->assertOk()->json('data');
        $this->assertSame(1, $queue['total']);
        $this->assertSame(1, $queue['mapped_total']);
        $this->assertSame(1, collect($queue['groups'])->keyBy('key')['upload']['count']);

        $contrib = $this->getJson(self::EDITOR_CONTRIBUTION_ENDPOINT.$query)->assertOk()->json('data');
        $this->assertSame(1, $contrib['summary']['unique_assigned_contents_count']);
        $contribById = collect($contrib['items'])->keyBy('account_id');
        $this->assertSame(1, $contribById[$this->crtEditor->id]['assigned_count']);
        $this->assertSame(1, $contribById[$this->crtEditor->id]['completed_count']);
        $this->assertSame(1, $contribById[$this->crtEditorSecond->id]['assigned_count']);
        $this->assertSame(0, $contribById[$this->crtEditorSecond->id]['completed_count']);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchWorksheetContents(string $query = ''): array
    {
        $separator = str_contains($query, '?') ? '&' : '?';

        return $this->getJson(self::WORKSHEET_ENDPOINT.$query.$separator.'per_page=100')
            ->assertOk()
            ->json('data');
    }

    /**
     * @return list<int>
     */
    private function worksheetContentIds(string $query = ''): array
    {
        return array_values(array_map('intval', array_column($this->fetchWorksheetContents($query), 'id')));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function insertCalendarPlan(array $overrides = []): void
    {
        DB::table('calendar_plans')->insert(array_merge([
            'app' => 'app:1',
            'type' => 'Video',
            'date' => '2026-12-10',
            'amount' => 5,
            'color' => '#3A5A40',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function insertKpi(array $overrides = []): void
    {
        DB::table('kpis')->insert(array_merge([
            'user_id' => $this->mktStaff->id,
            'kpi_type' => CreativeDeskDashboardFilter::KPI_TYPE_MARKETING,
            'app' => 'app:1',
            'type' => 'Video',
            'work_date' => '2026-12-10',
            'upload_date' => '2026-12-12',
            'amount' => 5,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function insertContent(array $overrides = []): int
    {
        $now = now();

        return (int) DB::table('contents')->insertGetId(array_merge([
            'title' => 'Konten Konsistensi Uji',
            'app' => 'app:1',
            'type' => 'Video',
            'type_no' => null,
            'created_date' => '2026-12-05',
            'upload_date' => '2026-12-15',
            'script_status' => 'script:1',
            'talent_status' => null,
            'talent_name' => null,
            'creative_status' => 'creative:1',
            'qc_status' => 'qc:1',
            'priority' => 'priority:1',
            'link' => null,
            'notes' => null,
            'sheet' => null,
            'marketing_user_id' => $this->mktStaff->id,
            'editor_account_id' => null,
            'script_ready_at' => null,
            'talent_done_at' => null,
            'creative_done_at' => null,
            'link_at' => null,
            'qc_at' => null,
            'published_url' => null,
            'published_date' => null,
            'published_by' => null,
            'archived' => false,
            'revision' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ], $overrides));
    }

    private function insertEditorEvent(int $contentId, ?string $fromValue, ?string $toValue, string $at): int
    {
        return (int) DB::table('events')->insertGetId([
            'content_id' => $contentId,
            'user_id' => $this->admin->id,
            'field' => CreativeDeskDashboardFilter::EVENT_FIELD_EDITOR,
            'from_value' => $fromValue,
            'to_value' => $toValue,
            'reason' => null,
            'at' => $at,
        ]);
    }
}
