# Laporan Uji Konsistensi Filter Dashboard dan Worksheet CreativeDesk (SAV-34)

- **Parent User Story:** `SAV-9` (Dashboard-to-Worksheet Navigation)
- **Subtask:** `SAV-34` (BE: Dashboard/Worksheet Filter Consistency Tests)
- **Baseline Branch:** `dev` (dibangun di atas PR `#203` `SAV-11` / `SAV-51` + `SAV-12` / `SAV-55` pada commit `1e1b782` dan merge lokal PR `#201` `SAV-8` / `SAV-29` pada commit `6b53cfc`)
- **File Pengujian:** [DashboardWorksheetFilterConsistencyTest.php](../../tests/Feature/CreativeDesk/DashboardWorksheetFilterConsistencyTest.php)
- **Timezone Acuan:** `Asia/Jakarta` (WIB)

---

## 1. Ringkasan dan Batasan Scope

Pengujian integrasi backend ini memverifikasi konsistensi hasil record konten, agregasi indikator, dan perilaku parameter filter antara seluruh endpoint Dashboard CreativeDesk dengan endpoint daftar konten Worksheet:

- Dashboard Filters: `GET /api/creative-desk/dashboard/filters` (`SAV-3` / `SAV-16`)
- Dashboard KPI Summary: `GET /api/creative-desk/dashboard/kpi` (`SAV-5` / `SAV-20`)
- Dashboard Deadlines: `GET /api/creative-desk/dashboard/deadlines` (`SAV-6` / `SAV-23` + `SAV-56`)
- Dashboard Production Queue: `GET /api/creative-desk/dashboard/production-queue` (`SAV-7` / `SAV-26` + `SAV-55`)
- Dashboard Editor Contributions: `GET /api/creative-desk/dashboard/editor-contributions` (`SAV-8` / `SAV-29`)
- Worksheet Contents: `GET /api/creative-desk/contents` (`SAV-11` / `SAV-51`, PR `#203`)

Batasan scope pengujian:

1. Fokus pengujian berada pada level query, data sumber, agregasi backend, dan kontrak parameter filter.
2. Pengujian tampilan atau interaksi UI (`SAV-47`) serta validasi penuh kontrak endpoint Create/Update Worksheet (`SAV-45`) berada di luar scope tiket ini.
3. Tidak dilakukan perubahan aturan bisnis pada modul Dashboard maupun Worksheet. Seluruh perbedaan business rule atau dukungan parameter filter dicatat sebagai temuan untuk ditindaklanjuti pada tiket pemilik implementasi.
4. Pada baseline gabungan PR `#203` dan PR `#201`, satu fixture pada `CreativeDeskDashboardEditorContributionTest::test_reports_missing_history_missing_completion_timestamp_and_invalid_event_account_without_assumptions` disesuaikan karena seeder `SAV-55` sudah menyediakan `creative:1..7` (`creative:6 = Upload`, `creative:7 = Tayang`) dan menggeser `creative:2` menjadi `Syuting`, tanpa mengubah kode service produksi.

---

## 2. Matriks Skenario Uji

| ID | Test Case (`DashboardWorksheetFilterConsistencyTest`) | Acuan Fitur | Data Uji & Filter yang Digunakan | Ekspektasi | Hasil Aktual | Status |
|---|---|---|---|---|---|---|
| `TC-01` | `test_shared_filter_contract_auth_and_validation_errors_match_between_dashboard_and_worksheet` | `SAV-3` / `SAV-16`, `SAV-51` | Guest tanpa login; parameter invalid (`month` + `date_from`/`date_to`, `date_from` tanpa `date_to`, `date_to < date_from`, `apps[]`/`types[]`/`statuses[]`/`division_ids[]`/`editor_ids[]` tidak dikenal, nilai duplikat, parameter non-array); query valid `current_month`, `month=2026-11`, dan `date_range` multi-filter | Seluruh endpoint mengembalikan `401` untuk guest, `422` dengan error key identik untuk parameter invalid, serta blok `data.filter` Dashboard sama persis dengan `meta.filter` Worksheet dan periode `data.defaults` | Seluruh endpoint Dashboard dan Worksheet mengembalikan status `401`/`422` dan blok `filter` ter-normalisasi yang identik | PASS |
| `TC-02` | `test_content_based_dimensions_and_repository_base_match_worksheet_across_filter_combinations` | `SAV-3` / `SAV-16`, `SAV-51` | Konten aktif lintas `app:1`/`app:8`, tipe `Video`/`Carousel`/`Singlepost`, status `creative:1..7`, Editor aktif, Editor nonaktif (`is_active = false`), divisi `MKT`/`CRT`/`OPS`, akun `division_id = null`, `editor_account_id = null`, konten arsip (`archived = true`), dan konten di luar periode (`2026-11`); diuji per filter tunggal dan kombinasi penuh | Urutan ID konten dari `CreativeDeskDashboardRepository::contentsQuery(..., dateColumn: 'created_date')` sama 1:1 dengan `GET /api/creative-desk/contents`; konten arsip dikecualikan; akun nonaktif dipertahankan; `division_ids[]` mengecualikan akun `division_id = null` dan tanpa Editor | Urutan ID dan aturan inklusi/eksklusi sama persis pada seluruh 10 kombinasi skenario filter | PASS |
| `TC-03` | `test_kpi_target_rules_follow_sav5_and_content_realization_consistency_with_worksheet` | `SAV-5` / `SAV-20`, `SAV-51` | `calendar_plans` (nilai normal, `NULL` seluruhnya), `kpis` (`target = 0`, `marketing`, `creative`), konten sama-periode (`Ready` vs `Draft`) dan konten lintas-periode (`created_date` Nov, `script_ready_at` dan `creative_done_at` Des) | Target divalidasi sesuai formula `SAV-5` tanpa menyamakan target dengan jumlah Worksheet; `calendar.realization` sama dengan subset Worksheet `script_status_option.semantic = 'Ready'` pada periode + `apps[]` + `types[]`; realisasi individu sama-periode (`Carousel`) cocok dengan subset `creative_done_at` Worksheet; perbedaan `F-01` dan `F-02` terdeteksi | Target `unavailable` dan `zero` (`achievement = null`) akurat; `calendar.realization` (`1`) dan `Carousel` (`1`) cocok pada kondisi sejajar, sementara `F-01` dan `F-02` terverifikasi | PASS |
| `TC-04` | `test_deadline_categories_consistency_and_cross_period_gaps_with_worksheet` | `SAV-6` / `SAV-23`, `SAV-56`, `SAV-51` | Posisi hari `2026-12-10` WIB; konten `upcoming` (`H+1`, `H+3`), `due_today`, `overdue` bulan sama (`Trend` dan `Urgent`, Editor nonaktif), konten sudah tayang (`published_date != null`), `upload_date = null`, H+4 jauh, arsip, serta tunggakan `overdue` Nov dan `due_today` Des yang dibuat di Nov (`month=2026-12&apps[]=app:1&types[]=Video&division_ids[]=CRT`) | Pada konten belum tayang dalam periode yang sama, partisi `upload_date` berdasarkan `deadline_from`/`deadline_to` dari `/deadlines` cocok dengan hitungan Dashboard (`upcoming = 2`, `due_today = 1`, `overdue` bulan sama `= 2`); `F-03` terdeteksi untuk tunggakan lintas periode dan konten tayang | Seluruh kategori sama-periode cocok tepat; tunggakan lintas periode (`SAV-56`) dan keterbatasan parameter Worksheet terkonfirmasi pada `F-03` | PASS |
| `TC-05` | `test_production_queue_stage_classification_consistency_and_gaps_with_worksheet` | `SAV-7` / `SAV-26`, `SAV-55`, `SAV-51` | Konten belum tayang sama-periode pada `app:8` untuk seluruh status `SAV-55` (`creative:1..7`) dan satu status unmapped (`creative:99`), termasuk `upload_date = null`, `editor_account_id = null`, akun nonaktif, dan `division_id = null`; ditambah konten lintas-periode (`upload_date` vs `created_date`) dan konten sudah tayang pada `app:1` | Pada slice sama-periode belum tayang (`app:8`), masing-masing bucket (`Skrip = 1`, `Editing = 2`, `QC = 1`, `Revisi = 1`, `Upload = 1`, `mapped_total = 6`, `unmapped_count = 1`) cocok dengan filter `statuses[]` Worksheet, sedangkan `Tayang` (`creative:7`) keluar dari antrean; `F-04` terdeteksi pada `app:1` | Klasifikasi `SAV-55` cocok 1:1 per tahap pada slice sejajar dan mengecualikan `Tayang`; perbedaan `F-04` terkonfirmasi | PASS |
| `TC-06` | `test_editor_contribution_assigned_and_completed_consistency_and_historical_gaps_with_worksheet` | `SAV-8` / `SAV-29`, `SAV-51` | Slice sejajar tanpa reassignment (`app:8`) mencakup Editor aktif, nonaktif, `MKT`, dan tanpa divisi (dengan penugasan belum selesai agar `assigned_count != completed_count`); slice reassignment (`app:1`); dan slice tanpa histori `events`, tanpa `creative_done_at`, serta lintas periode (`app:2`) | `assigned_count` dan `completed_count` terpisah tegas; pada `app:8` jumlah item Worksheet per Editor dan per divisi cocok dengan `assigned_count`, dan subset `creative_done_at != null` cocok dengan `completed_count`; pada `app:1` dan `app:2`, `F-05` terdeteksi | Slice sejajar cocok 100% per Editor dan per divisi; perbedaan reassignment, data tanpa histori, dan lintas periode terverifikasi pada `F-05` | PASS |
| `TC-07` | `test_wib_timezone_midnight_boundary_and_inclusive_period_edges_match_across_dashboard_and_worksheet` | `SAV-3`, `SAV-5`..`SAV-8`, `SAV-51` | Pergantian tanggal pada `2026-11-30 18:00:00 UTC` (`2026-12-01 01:00:00 WIB`); batas inklusif `date_from=2026-12-01&date_to=2026-12-10` dengan record tepat di `2026-11-30 23:59:59`, `2026-12-01 00:00:00`, `2026-12-10 23:59:59`, dan `2026-12-11 00:00:00` | Default `current_month` bergeser ke `2026-12` pada seluruh endpoint sesuai WIB; batas bawah `2026-12-01 00:00:00` dan batas atas `2026-12-10 23:59:59` masuk, sedangkan `2026-11-30 23:59:59` dan `2026-12-11 00:00:00` keluar (kecuali `overdue` sesuai `SAV-56`) | Seluruh endpoint Dashboard dan Worksheet konsisten pada pergantian hari WIB dan keempat titik batas waktu | PASS |
| `TC-08` | `test_zero_values_empty_dataset_and_unmapped_or_archived_options_handle_gracefully` | `SAV-3`, `SAV-5`..`SAV-8`, `SAV-51` | Periode kosong `month=2026-08`; opsi arsip `app:archived` dan `creative:archived` (semantic tidak terpetakan); event dengan target akun tidak valid (`999999`) | Periode kosong mengembalikan `200 OK` dengan `0`/`[]`/`null` eksplisit; master `/filters` menyembunyikan opsi arsip, tetapi filter historis `apps[]=app:archived&statuses[]=creative:archived` tetap diterima `200 OK` di Dashboard dan Worksheet; event invalid dilaporkan di `data_limitations` | Seluruh endpoint mengembalikan `200 OK` tanpa error server, menjaga opsi arsip untuk filter historis, dan melaporkan `invalid_assignment_event_count = 1` | PASS |
| `TC-09` | `test_no_duplicate_records_when_contents_have_multiple_events_kpis_and_calendar_plans` | `SAV-3`, `SAV-5`..`SAV-8`, `SAV-51` | 1 konten aktif dengan 5 baris `events` (termasuk reassignment berulang `A -> B -> A`, ubah deadline, ubah status), 3 baris `kpis` pada slot `(app, type, work_date)` sama, dan 2 baris `calendar_plans` | Worksheet `meta.total = 1`; `calendar.target = 10` (tidak berlipat oleh 3 baris `kpis`) dan `calendar.realization = 1`; `deadlines` hitung maksimal `1`; `production-queue.total = 1`; `editor-contributions` menghitung `unique_assigned_contents_count = 1` dan `assigned_count = 1` per Editor | Tidak ada duplikasi hitungan di Worksheet maupun di keempat endpoint Dashboard | PASS |

---

## 3. Temuan Ketidaksesuaian dan Rekomendasi Tiket Pemilik

Seluruh temuan berikut bukan bug crash, melainkan perbedaan cakupan filter, kolom tanggal acuan, dan atribusi historis antara agregasi Dashboard dengan endpoint daftar Worksheet (`GET /api/creative-desk/contents`) yang memengaruhi navigasi drilldown (`SAV-9`):

### `F-01` - KPI Calendar mengabaikan filter status/Editor/divisi dan memfilter `script_status = Ready`
- **Kondisi aktual:** `CreativeDeskDashboardKpiService` (`SAV-20`) mengabaikan `statuses[]`, `editor_ids[]`, dan `division_ids[]` pada `calendar`, serta menghitung realisasi berdasarkan `options(key = 'script', semantic = 'Ready')`. Sementara `GET /api/creative-desk/contents` (`SAV-51`) menerapkan seluruh parameter filter tersebut dan belum memiliki filter `script_status`.
- **Dampak:** Mengirim filter aktif Dashboard (`statuses[]`, `editor_ids[]`, `division_ids[]`) langsung ke Worksheet saat drilldown KPI Calendar menghasilkan jumlah record yang berbeda.
- **Tiket pemilik rekomendasi:** `SAV-33` / `SAV-45` (batasi parameter drilldown KPI Calendar agar tidak meneruskan filter staf/status dan definisikan penanganan parameter `script_status` bila drilldown KPI Calendar didukung).

### `F-02` - KPI Individual memakai tanggal selesai dan kolom staf khusus
- **Kondisi aktual:** `CreativeDeskDashboardKpiService` menghitung realisasi `marketing` dari `contents.marketing_user_id` dengan periode `contents.script_ready_at`, serta realisasi `creative` dari `contents.editor_account_id` dengan periode `contents.creative_done_at`. Sementara Worksheet menyaring `contents.created_date` dan `contents.editor_account_id` saja.
- **Dampak:** Konten yang dibuat di bulan sebelumnya lalu selesai di bulan berjalan masuk ke realisasi KPI bulan berjalan, tetapi tidak tampil pada daftar Worksheet bulan berjalan; akun Marketing yang bukan Editor tidak muncul melalui `editor_ids[]` Worksheet.
- **Tiket pemilik rekomendasi:** `SAV-33` / `SAV-45` / `SAV-51`.

### `F-03` - Deadline Monitoring memakai `upload_date`, belum tayang, dan `overdue` lintas periode
- **Kondisi aktual:** `CreativeDeskDashboardDeadlineService` (`SAV-23` + `SAV-56`) menyaring `contents.upload_date` dengan `published_date IS NULL`, serta membiarkan kategori `overdue` menarik seluruh tunggakan dari periode sebelum filter aktif. Sementara `GET /api/creative-desk/contents` menyaring `contents.created_date` dan belum menyediakan parameter rentang `upload_date`, kategori deadline, atau filter `unpublished`.
- **Dampak:** Jika pengguna membuka Worksheet dari kartu `Upcoming`, `Due Today`, atau `Overdue` menggunakan parameter `month` atau `date_from`/`date_to` yang sekarang ada di Worksheet, tunggakan periode sebelumnya tidak muncul dan konten yang sudah tayang ikut terbawa.
- **Tiket pemilik rekomendasi:** `SAV-51` / `SAV-45` / `SAV-33`.

### `F-04` - Production Queue memakai `upload_date` (fallback `created_date`) dan mengecualikan konten tayang
- **Kondisi aktual:** `CreativeDeskDashboardProductionQueueService` (`SAV-26` + `SAV-55`) menyaring periode berdasarkan `upload_date` (fallback `created_date` saat `upload_date IS NULL`), mengecualikan `published_date IS NOT NULL` serta status `Tayang` (`creative:7`). Sementara Worksheet memakai `created_date` dan tetap menyertakan konten yang sudah tayang.
- **Dampak:** Angka per tahap pada Production Queue dan daftar konten Worksheet pada filter `month` yang sama akan berbeda jika ada konten lintas bulan (`created_date` dan `upload_date` beda bulan) atau konten dengan `published_date` terisi sebelum status diubah.
- **Tiket pemilik rekomendasi:** `SAV-51` / `SAV-45` / `SAV-33`.

### `F-05` - Editor Contributions memakai atribusi historis `events` sedangkan Worksheet memakai `editor_account_id` terkini
- **Kondisi aktual:** `CreativeDeskDashboardEditorContributionService` (`SAV-29`) menghitung `assigned_count` berdasarkan `events(field = 'editor_account_id')` pada `events.at` dan `completed_count` berdasarkan Editor historis pada saat `contents.creative_done_at` (serta melaporkan data tanpa histori/timestamp pada `data_limitations`). Sebaliknya, Worksheet hanya menyaring `contents.editor_account_id` saat ini pada `contents.created_date`.
- **Dampak:** Saat terjadi reassignment Editor setelah pengerjaan selesai, penugasan lintas bulan, atau data lama yang belum memiliki baris histori di `events`, jumlah konten pada Worksheet untuk `editor_ids[]` tidak sama dengan `assigned_count` maupun `completed_count`.
- **Tiket pemilik rekomendasi:** `SAV-45` / `SAV-33` / `SAV-51`.

### `F-06` - Sinkronisasi dokumentasi Production Queue terhadap master status `SAV-55`
- **Kondisi aktual:** Implementasi `CreativeDeskDashboardProductionQueueService` dan `CreativeDeskOptionSeeder` pada PR `#198` / PR `#203` (`SAV-55`) sudah mengelompokkan berdasarkan `creative_status` (`creative:1..6`, mengecualikan `creative:7` `Tayang`), namun [docs/api/creative-desk-dashboard.md](../api/creative-desk-dashboard.md) bagian Production Queue masih mencantumkan aturan tiga kolom (`script`, `creative`, `qc`) sebelum `SAV-55`.
- **Dampak:** Pembaca kontrak API Dashboard dapat mengacu ke kriteria kelompok lama sebelum pembaruan `SAV-55` disinkronkan ke dokumen API Dashboard.
- **Tiket pemilik rekomendasi:** `SAV-55` / pembaruan [docs/api/creative-desk-dashboard.md](../api/creative-desk-dashboard.md) setelah `SAV-55` final.

---

## 4. Hasil Verifikasi dan Perintah Reproduksi

Seluruh pengujian dijalankan pada database SQLite `:memory:` sesuai konfigurasi `phpunit.xml` setelah seluruh perubahan selesai:

| Perintah | Hasil Aktual |
|---|---|
| `./vendor/bin/pint --test` | PASS (`{"tool":"pint","result":"passed"}`) |
| `php artisan test tests/Feature/CreativeDesk/DashboardWorksheetFilterConsistencyTest.php` | PASS (9 passed, 478 assertions) |
| `php artisan test tests/Feature/CreativeDesk tests/Unit/CreativeDeskDashboardFilterTest.php tests/Feature/Database` | PASS (227 passed, 2807 assertions) |
