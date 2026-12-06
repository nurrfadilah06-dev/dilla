<?php
namespace App\Http\Controllers;
use App\Models\Employee; use App\Models\User; use App\Services\DebtPaymentService; use App\Services\EmployeeAccountService;
use App\Support\MenuAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request; use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Validator; use Illuminate\Support\Facades\Storage; use Illuminate\Validation\Rule;
class ModuleController extends Controller
{
 private function normalizeFilterValue(string $type, mixed $value): mixed
 {
     if (!is_string($value)) {
         return $value;
     }

     $value = trim($value);
     if ($value === '') {
         return '';
     }

     if ($type === 'date') {
         foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y'] as $format) {
             $date = \DateTime::createFromFormat($format, $value);
             if ($date && $date->format($format) === $value) {
                 return $date->format('Y-m-d');
             }
         }

         return $value;
     }

     if ($type === 'month') {
         foreach (['Y-m', 'm/Y', 'm-Y'] as $format) {
             $date = \DateTime::createFromFormat($format, $value);
             if ($date && $date->format($format) === $value) {
                 return $date->format('Y-m');
             }
         }

         return $value;
     }

     return $value;
 }
private function definition(string $module, string $ability = 'read'): array
 {
     $d = config("simlji.$module");
     abort_unless($d && $module !== 'profit-loss', 404);
     // Izin granular read/write/delete; modul lama tetap
     // memakai daftar roles sebagai fallback.
     $roles = match ($ability) {
         'write' => $d['write_roles'] ?? config("simlji_permissions.{$module}.write") ?? $d['roles'],
         'delete' => $d['delete_roles'] ?? config("simlji_permissions.{$module}.delete") ?? $d['write_roles'] ?? config("simlji_permissions.{$module}.write") ?? $d['roles'],
         default => $d['read_roles'] ?? config("simlji_permissions.{$module}.read") ?? $d['roles'],
     };
     abort_unless(auth()->user()->hasRole($roles), 403);

     return $d;
 }
 private function ensureAction(string $module, string $action): void
 {
     abort_unless(
         MenuAccess::allowsAction(auth()->user(), $module, $action),
         403,
         'Anda tidak memiliki izin tindakan "' . (config("otorisasi.action_labels.$action") ?? $action) . '" pada menu ini.'
     );
 }
 private function scopedQuery(string $module,array $d){$q=DB::table($d['table']);$u=auth()->user(); if($u->role==='staff'){abort_unless($u->employee_id && $u->employee()->exists(),403,'Akun karyawan belum ditautkan ke data karyawan. Hubungi HRD.'); if($module==='employees')$q->where('id',$u->employee_id); elseif(in_array($module,['attendances','activities','payrolls']))$q->where('employee_id',$u->employee_id); else abort(403);} return $q;}
 /**
  * Ringkasan sisa tagihan per invoice untuk teks bantuan pada form Pembayaran.
  *
  * Angka "terbayar" dihitung dari tabel `payments` (satu-satunya sumber
  * kebenaran uang masuk), bukan dari kolom `invoices.amount_paid`, agar teks
  * bantuan selalu sama dengan pemeriksaan `assertPaymentWithinOutstanding()`.
  * Saat mengubah pembayaran, transaksi yang sedang diubah dikecualikan supaya
  * "sisa" yang tampil = nominal maksimum yang masih boleh disimpan.
  */
 private function invoiceBalances(?int $excludePaymentId = null): array
 {
     $paid = DB::table('payments')
         ->selectRaw('invoice_id, COALESCE(SUM(amount), 0) as paid')
         ->when($excludePaymentId, fn ($q) => $q->where('id', '<>', $excludePaymentId))
         ->groupBy('invoice_id');

     return DB::table('invoices')
         ->leftJoinSub($paid, 'p', 'p.invoice_id', '=', 'invoices.id')
         ->select('invoices.id', 'invoices.invoice_number', 'invoices.total_amount', 'invoices.status', DB::raw('COALESCE(p.paid, 0) as paid'))
         ->orderBy('invoices.invoice_number')
         ->get()
         ->mapWithKeys(function ($row): array {
             $total = round((float) $row->total_amount, 2);
             $paidTotal = round((float) $row->paid, 2);

             return [(string) $row->id => [
                 'number' => (string) $row->invoice_number,
                 'total' => $total,
                 'paid' => $paidTotal,
                 'remaining' => round($total - $paidTotal, 2),
                 'status' => (string) $row->status,
             ]];
         })->all();
 }

 private function relationOptions(array $d): array {$out=[];foreach($d['fields'] as $f){if(($f['type']??'')==='relation'){$table=$f['relation'];$label=match($table){'employees'=>'name','clients'=>'company_name','orders'=>'order_number','invoices'=>'invoice_number','partners'=>'name','products'=>'name','utang'=>'name','expense_categories'=>'name','asset_categories'=>'name','system_designs'=>'title',default=>'id'};$out[$f['name']]=DB::table($table)->orderBy($label)->pluck($label,'id');}}return $out;}
 private function listingConfiguration(string $module): array
 {
     $employeeName = [
         'table' => 'employees',
         'local_key' => 'employee_id',
         'remote_key' => 'id',
         'column' => 'name',
     ];
     $clientName = [
         'table' => 'clients',
         'local_key' => 'client_id',
         'remote_key' => 'id',
         'column' => 'company_name',
     ];

     $configurations = [
         'employees' => [
             'filters' => [
                 'department' => ['label' => 'Departemen', 'type' => 'select', 'column' => 'department', 'options_source' => ['table' => 'employees', 'column' => 'department'], 'empty_label' => 'Semua Departemen'],
                 'employment_status' => ['label' => 'Status Kepegawaian', 'type' => 'select', 'column' => 'employment_status', 'options' => ['Tetap', 'Kontrak', 'Magang', 'Nonaktif'], 'empty_label' => 'Semua Status'],
                 'join_date_from' => ['label' => 'Tanggal Bergabung Dari', 'type' => 'date', 'column' => 'join_date', 'operator' => '>='],
                 'join_date_to' => ['label' => 'Tanggal Bergabung Sampai', 'type' => 'date', 'column' => 'join_date', 'operator' => '<='],
             ],
             'ranges' => [['start' => 'join_date_from', 'end' => 'join_date_to']],
             'search_columns' => ['employee_code', 'name', 'email', 'phone', 'position'],
         ],
         'attendances' => [
             'filters' => [
                 'nama' => ['label' => 'Nama Karyawan', 'type' => 'relation_text', 'relation' => $employeeName],
                 'tanggal_mulai' => ['label' => 'Tanggal Mulai', 'type' => 'date', 'column' => 'attendance_date', 'operator' => '>='],
                 'tanggal_akhir' => ['label' => 'Tanggal Akhir', 'type' => 'date', 'column' => 'attendance_date', 'operator' => '<='],
                 'status' => ['label' => 'Status Kehadiran', 'type' => 'select', 'column' => 'status', 'options' => ['Hadir', 'Terlambat', 'Izin', 'Sakit', 'Alpha'], 'empty_label' => 'Semua Status'],
             ],
             'ranges' => [['start' => 'tanggal_mulai', 'end' => 'tanggal_akhir']],
             'search_columns' => ['attendance_date', 'check_in', 'check_out', 'status', 'notes'],
             'search_relations' => [$employeeName],
         ],
         'activities' => [
             'filters' => [
                 'nama' => ['label' => 'Nama Karyawan', 'type' => 'relation_text', 'relation' => $employeeName],
                 'tanggal_mulai' => ['label' => 'Tanggal Aktivitas Dari', 'type' => 'date', 'column' => 'activity_date', 'operator' => '>='],
                 'tanggal_akhir' => ['label' => 'Tanggal Aktivitas Sampai', 'type' => 'date', 'column' => 'activity_date', 'operator' => '<='],
                 'status' => ['label' => 'Status Aktivitas', 'type' => 'select', 'column' => 'status', 'options' => ['Belum Dimulai', 'Proses', 'Selesai', 'Tertunda'], 'empty_label' => 'Semua Status'],
             ],
             'ranges' => [['start' => 'tanggal_mulai', 'end' => 'tanggal_akhir']],
             'search_columns' => ['title', 'description'],
             'search_relations' => [$employeeName],
         ],
         'payrolls' => [
             'filters' => [
                 'nama' => ['label' => 'Nama Karyawan', 'type' => 'relation_text', 'relation' => $employeeName],
                 'periode_dari' => ['label' => 'Periode Gaji Dari', 'type' => 'month', 'column' => 'payroll_period', 'operator' => '>='],
                 'periode_sampai' => ['label' => 'Periode Gaji Sampai', 'type' => 'month', 'column' => 'payroll_period', 'operator' => '<='],
                 'status' => ['label' => 'Status Pembayaran', 'type' => 'select', 'column' => 'status', 'options' => ['Draft', 'Disetujui', 'Dibayar'], 'empty_label' => 'Semua Status'],
             ],
             'ranges' => [['start' => 'periode_dari', 'end' => 'periode_sampai']],
             'search_columns' => ['payroll_period', 'status'],
             'search_relations' => [$employeeName],
         ],
         'partners' => [
             'filters' => [
                 'status' => ['label' => 'Status Mitra', 'type' => 'select', 'column' => 'status', 'options' => ['Calon Mitra', 'Aktif', 'Tidak Aktif', 'Berakhir', 'Dihentikan'], 'empty_label' => 'Semua Status'],
                 'type' => ['label' => 'Bidang Kerja Sama', 'type' => 'select', 'column' => 'type', 'options' => ['Kerja Sama', 'Jasa', 'Produk', 'Pendidikan', 'Pelatihan', 'Teknologi', 'Riset', 'Lainnya'], 'empty_label' => 'Semua Bidang'],
                 'internal_pic' => ['label' => 'PIC Internal', 'type' => 'select', 'column' => 'internal_pic', 'options_source' => ['table' => 'partners', 'column' => 'internal_pic'], 'empty_label' => 'Semua PIC'],
                 'start_date_from' => ['label' => 'Kerja Sama Dari', 'type' => 'date', 'column' => 'start_date', 'operator' => '>='],
                 'start_date_to' => ['label' => 'Kerja Sama Sampai', 'type' => 'date', 'column' => 'start_date', 'operator' => '<='],
             ],
             'ranges' => [['start' => 'start_date_from', 'end' => 'start_date_to']],
             'search_columns' => ['partner_code', 'name', 'partner_name', 'contact_name', 'email', 'phone', 'npwp', 'internal_pic'],
         ],
         'products' => [
             'filters' => [
                 'status' => ['label' => 'Status Produk', 'type' => 'select', 'column' => 'status', 'options' => ['Aktif', 'Nonaktif'], 'empty_label' => 'Semua Status'],
             ],
             'search_columns' => ['product_code', 'name', 'category'],
         ],
         'clients' => [
             'filters' => [
                 'status' => ['label' => 'Status Klien', 'type' => 'select', 'column' => 'status', 'options' => ['Aktif', 'Nonaktif', 'Prospek'], 'empty_label' => 'Semua Status'],
             ],
             'search_columns' => ['client_code', 'company_name', 'contact_name', 'email', 'phone'],
         ],
         'orders' => [
             'filters' => [
                 'nama_klien' => ['label' => 'Nama Klien', 'type' => 'relation_text', 'relation' => $clientName],
                 'tanggal_mulai' => ['label' => 'Tanggal Pesanan Dari', 'type' => 'date', 'column' => 'order_date', 'operator' => '>='],
                 'tanggal_akhir' => ['label' => 'Tanggal Pesanan Sampai', 'type' => 'date', 'column' => 'order_date', 'operator' => '<='],
                 'status' => ['label' => 'Status Pesanan', 'type' => 'select', 'column' => 'status', 'options' => ['Pesanan Baru', 'Penawaran', 'Menunggu', 'Disetujui', 'Diproses', 'Selesai', 'Dibatalkan'], 'empty_label' => 'Semua Status'],
             ],
             'ranges' => [['start' => 'tanggal_mulai', 'end' => 'tanggal_akhir']],
             'search_columns' => ['order_number', 'description'],
             'search_relations' => [$clientName],
         ],
         'contracts' => [
             'filters' => [
                 'nama_klien' => ['label' => 'Nama Klien', 'type' => 'relation_text', 'relation' => $clientName],
                 'tanggal_akhir_dari' => ['label' => 'Kontrak Berakhir Dari', 'type' => 'date', 'column' => 'end_date', 'operator' => '>='],
                 'tanggal_akhir_sampai' => ['label' => 'Kontrak Berakhir Sampai', 'type' => 'date', 'column' => 'end_date', 'operator' => '<='],
                 'status' => ['label' => 'Status Kontrak', 'type' => 'select', 'column' => 'status', 'options' => ['Draft', 'Aktif', 'Berakhir', 'Dibatalkan'], 'empty_label' => 'Semua Status'],
             ],
             'ranges' => [['start' => 'tanggal_akhir_dari', 'end' => 'tanggal_akhir_sampai']],
             'search_columns' => ['contract_number', 'title'],
             'search_relations' => [$clientName],
         ],
         'assets' => [
             'filters' => [
                 'category' => ['label' => 'Kategori Aset', 'type' => 'select', 'column' => 'category', 'options_source' => ['table' => 'assets', 'column' => 'category'], 'empty_label' => 'Semua Kategori'],
                 'acquisition_date_from' => ['label' => 'Tanggal Perolehan Dari', 'type' => 'date', 'column' => 'acquisition_date', 'operator' => '>='],
                 'acquisition_date_to' => ['label' => 'Tanggal Perolehan Sampai', 'type' => 'date', 'column' => 'acquisition_date', 'operator' => '<='],
                 'asset_condition' => ['label' => 'Kondisi Aset', 'type' => 'select', 'column' => 'asset_condition', 'options' => ['Baik', 'Perlu Perbaikan', 'Rusak'], 'empty_label' => 'Semua Kondisi'],
                 'status' => ['label' => 'Status Aset', 'type' => 'select', 'column' => 'status', 'options' => ['Tersedia', 'Dipakai', 'Dihapuskan'], 'empty_label' => 'Semua Status'],
             ],
             'ranges' => [['start' => 'acquisition_date_from', 'end' => 'acquisition_date_to']],
             'search_columns' => ['asset_code', 'name', 'category', 'assigned_to'],
         ],
         'legal_documents' => [
             'filters' => [
                 'expires_from' => ['label' => 'Kedaluwarsa Dari', 'type' => 'date', 'column' => 'expires_at', 'operator' => '>='],
                 'expires_to' => ['label' => 'Kedaluwarsa Sampai', 'type' => 'date', 'column' => 'expires_at', 'operator' => '<='],
                 'status' => ['label' => 'Status Dokumen', 'type' => 'select', 'column' => 'status', 'options' => ['Berlaku', 'Segera Berakhir', 'Kedaluwarsa'], 'empty_label' => 'Semua Status'],
             ],
             'ranges' => [['start' => 'expires_from', 'end' => 'expires_to']],
             'search_columns' => ['document_name', 'document_number', 'issuer'],
         ],
         'invoices' => [
             'filters' => [
                 'nama_klien' => ['label' => 'Nama Klien', 'type' => 'relation_text', 'relation' => $clientName],
                 'tanggal_mulai' => ['label' => 'Tanggal Terbit Dari', 'type' => 'date', 'column' => 'issue_date', 'operator' => '>='],
                 'tanggal_akhir' => ['label' => 'Tanggal Terbit Sampai', 'type' => 'date', 'column' => 'issue_date', 'operator' => '<='],
                 'status' => ['label' => 'Status Invoice', 'type' => 'select', 'column' => 'status', 'options' => ['Draft', 'Terkirim', 'Sebagian Dibayar', 'Lunas', 'Jatuh Tempo', 'Dibatalkan'], 'empty_label' => 'Semua Status'],
             ],
             'ranges' => [['start' => 'tanggal_mulai', 'end' => 'tanggal_akhir']],
             'search_columns' => ['invoice_number'],
             'search_relations' => [
                 $clientName,
                 ['table' => 'orders', 'local_key' => 'order_id', 'remote_key' => 'id', 'column' => 'order_number'],
             ],
         ],
         'expenses' => [
             'filters' => [
                 'tanggal_mulai' => ['label' => 'Tanggal Pengeluaran Dari', 'type' => 'date', 'column' => 'expense_date', 'operator' => '>='],
                 'tanggal_akhir' => ['label' => 'Tanggal Pengeluaran Sampai', 'type' => 'date', 'column' => 'expense_date', 'operator' => '<='],
                 'category' => ['label' => 'Kategori Pengeluaran', 'type' => 'select', 'column' => 'category', 'options_source' => ['table' => 'expenses', 'column' => 'category'], 'empty_label' => 'Semua Kategori'],
                 'payment_method' => ['label' => 'Metode Pembayaran', 'type' => 'select', 'column' => 'payment_method', 'options' => ['Tunai', 'Transfer', 'Kartu', 'Lainnya'], 'empty_label' => 'Semua Metode'],
                  'obligation_status' => ['label' => 'Status Kewajiban', 'type' => 'select', 'column' => 'obligation_status', 'options' => ['Dibayar Langsung', 'Diutang'], 'empty_label' => 'Semua Kewajiban'],
                  'payment_status' => ['label' => 'Status Pembayaran', 'type' => 'select', 'column' => 'payment_status', 'options' => ['Belum Dibayar', 'Dibayar', 'Dibatalkan'], 'empty_label' => 'Semua Pembayaran'],
                 'status' => ['label' => 'Status Pengeluaran', 'type' => 'select', 'column' => 'status', 'options' => ['Draft', 'Menunggu Persetujuan', 'Disetujui', 'Dibayar', 'Dibatalkan'], 'empty_label' => 'Semua Status'],
             ],
             'ranges' => [['start' => 'tanggal_mulai', 'end' => 'tanggal_akhir']],
             'search_columns' => ['expense_number', 'description', 'category', 'item_name', 'recipient', 'pic_name', 'payment_reference'],
         ],
         'expense_categories' => ['filters' => [], 'ranges' => [], 'search_columns' => ['name', 'description']],
         'money_debts' => [
             'filters' => [
                 'tanggal_mulai' => ['label' => 'Transaksi Dari', 'type' => 'date', 'column' => 'transaction_date', 'operator' => '>='],
                 'tanggal_akhir' => ['label' => 'Transaksi Sampai', 'type' => 'date', 'column' => 'transaction_date', 'operator' => '<='],
                 'status' => ['label' => 'Status Utang', 'type' => 'select', 'column' => 'status', 'options' => ['Belum Dibayar', 'Dibayar Sebagian', 'Lunas', 'Jatuh Tempo', 'Dibatalkan'], 'empty_label' => 'Semua Status'],
             ],
             'ranges' => [['start' => 'tanggal_mulai', 'end' => 'tanggal_akhir']],
             'search_columns' => ['debt_number', 'creditor', 'purpose'],
         ],
         'goods_debts' => [
             'filters' => [
                 'tanggal_mulai' => ['label' => 'Diterima Dari', 'type' => 'date', 'column' => 'received_date', 'operator' => '>='],
                 'tanggal_akhir' => ['label' => 'Diterima Sampai', 'type' => 'date', 'column' => 'received_date', 'operator' => '<='],
                 'payment_status' => ['label' => 'Status Pembayaran', 'type' => 'select', 'column' => 'payment_status', 'options' => ['Belum Dibayar', 'Dibayar Sebagian', 'Lunas', 'Jatuh Tempo', 'Dibatalkan'], 'empty_label' => 'Semua Status'],
                 'receipt_status' => ['label' => 'Status Penerimaan', 'type' => 'select', 'column' => 'receipt_status', 'options' => ['Diterima', 'Sebagian', 'Dibatalkan'], 'empty_label' => 'Semua Penerimaan'],
             ],
             'ranges' => [['start' => 'tanggal_mulai', 'end' => 'tanggal_akhir']],
             'search_columns' => ['debt_number', 'supplier', 'item_name', 'specification'],
         ],
     ];

     return $configurations[$module] ?? ['filters' => [], 'ranges' => [], 'search_columns' => [], 'search_relations' => []];
 }
 public function index(Request $r, string $module)
 {
     $d = $this->definition($module);
     if ($module === 'attendances') {
         return app(AttendanceController::class)->index($r);
     }

     // Payroll lama sudah digabung ke /penggajian (Tim 1). Modul generik
     // tidak lagi merender daftar payroll sendiri agar tidak ada dua UI.
     // Parameter filter yang setara (kata kunci, periode, status) diteruskan
     // supaya tautan lama tetap menampilkan data yang dimaksud.
     if ($module === 'payrolls') {
         $legacy = $r->query();
         $query = array_filter([
             'q' => $legacy['q'] ?? $legacy['nama'] ?? null,
             'periode' => $legacy['periode'] ?? null,
             'status' => $legacy['status'] ?? null,
         ], fn ($value) => $value !== null && $value !== '');

         return redirect()->route('tim1.payroll.index', $query);
     }

     // Utang Uang & Utang Barang bukan dua menu terpisah, melainkan dua jenis
     // pada Pusat Utang (/utang). Daftar lama dialihkan ke sana; hak akses
     // tetap diperiksa lebih dulu agar tidak membocorkan data ke peran lain.
     if (in_array($module, ['money_debts', 'goods_debts'], true)) {
         abort_unless(\App\Support\MenuAccess::allowsMenu(auth()->user(), $module), 403);

         $legacy = $r->query();
         $query = array_filter([
             'jenis' => $module,
             'q' => $legacy['q'] ?? null,
             'status' => $legacy['status'] ?? null,
             'tanggal_mulai' => $legacy['tanggal_mulai'] ?? null,
             'tanggal_akhir' => $legacy['tanggal_akhir'] ?? null,
         ], fn ($value) => $value !== null && $value !== '');

         return redirect()->route('debts.index', $query);
     }

     if (auth()->user()->role === 'staff' && $module === 'employees') {
         $d['fields'] = array_values(array_filter(
             $d['fields'],
             fn ($f) => $f['name'] !== 'base_salary'
         ));
     }

     $table = $d['table'];
     $q = $this->scopedQuery($module, $d);
     $configuration = $this->listingConfiguration($module);
     $filterFields = $configuration['filters'];
     $isStaff = auth()->user()->role === 'staff';

     if ($isStaff && in_array($module, ['activities', 'attendances', 'payrolls'], true)) {
         unset($filterFields['nama']);
     }

     if ($isStaff && $module === 'activities') {
         $d['title'] = 'Aktivitas Saya';
         $configuration['search_relations'] = [];
     }

     foreach ($filterFields as $key => $field) {
         if (isset($field['options_source'])) {
             $source = $field['options_source'];
             $optionsQuery = DB::table($source['table']);
             if ($module === 'employees' && auth()->user()->role === 'staff') {
                 $optionsQuery->where('id', auth()->user()->employee_id);
             }

             $filterFields[$key]['options'] = $optionsQuery
                 ->whereNotNull($source['column'])
                 ->where($source['column'], '<>', '')
                 ->distinct()
                 ->orderBy($source['column'])
                 ->pluck($source['column'])
                 ->all();
         }
     }

     $rules = ['q' => ['nullable', 'string', 'max:150']];
     foreach ($filterFields as $key => $field) {
         $rules[$key] = match ($field['type']) {
             'date' => ['nullable', 'date_format:Y-m-d'],
             'month' => ['nullable', 'date_format:Y-m'],
             'select' => ['nullable', Rule::in($field['options'] ?? [])],
             'relation_text' => ['nullable', 'string', 'max:150'],
         };
     }

      $queryData = $r->query();
      foreach ($filterFields as $key => $field) {
          if (!array_key_exists($key, $queryData) || !in_array($field['type'], ['date', 'month'], true)) {
              continue;
          }

          $queryData[$key] = $this->normalizeFilterValue($field['type'], $queryData[$key]);
      }

     $filterKeys = array_merge(['q'], array_keys($filterFields));
     $hasFilters = count(array_intersect($filterKeys, array_keys($r->query()))) > 0;
      $validator = Validator::make($queryData, $rules);

     if ($validator->fails()) {
         return redirect()->route('modules.index', $module)
             ->withErrors($validator)
             ->withInput($r->query());
     }

     $validated = $hasFilters ? $validator->validated() : [];
     $searchValue = $hasFilters ? ($validated['q'] ?? '') : $r->old('q', $r->query('q', ''));
     $search = is_string($searchValue) ? trim($searchValue) : '';

     $filters = [];
     foreach ($filterFields as $key => $field) {
         $value = $hasFilters
             ? ($validated[$key] ?? '')
             : $r->old($key, $r->query($key, ''));

         if (in_array($field['type'], ['date', 'month'], true)) {
             $value = $this->normalizeFilterValue($field['type'], $value);
         }

         $filters[$key] = is_string($value) ? $value : '';
     }

     if ($search !== '') {
         $searchColumns = $configuration['search_columns'];
         $searchRelations = $configuration['search_relations'] ?? [];

         $q->where(function ($searchQuery) use ($searchColumns, $searchRelations, $search, $table) {
             foreach ($searchColumns as $column) {
                 $searchQuery->orWhere($table . '.' . $column, 'like', '%' . $search . '%');
             }

             foreach ($searchRelations as $relation) {
                 $searchQuery->orWhereExists(function ($relatedQuery) use ($relation, $search, $table) {
                     $relatedQuery->selectRaw('1')
                         ->from($relation['table'])
                         ->whereColumn(
                             $relation['table'] . '.' . $relation['remote_key'],
                             $table . '.' . $relation['local_key']
                         )
                         ->where($relation['table'] . '.' . $relation['column'], 'like', '%' . $search . '%');
                 });
             }
         });
     }

     if ($hasFilters) {
         foreach ($configuration['ranges'] ?? [] as $range) {
             $start = $this->normalizeFilterValue($filterFields[$range['start']]['type'] ?? 'date', $filters[$range['start']] ?? '');
             $end = $this->normalizeFilterValue($filterFields[$range['end']]['type'] ?? 'date', $filters[$range['end']] ?? '');

             if ($start !== '' && $end !== '' && $end < $start) {
                 return redirect()->route('modules.index', $module)
                     ->withErrors([
                         $range['end'] => 'Nilai akhir tidak boleh sebelum nilai mulai.',
                     ])
                     ->withInput($r->query());
             }
         }

         foreach ($filterFields as $key => $field) {
             $value = $filters[$key] ?? '';
             if ($value === '') {
                 continue;
             }

             if ($field['type'] === 'relation_text') {
                 $relation = $field['relation'];
                 $q->whereExists(function ($relatedQuery) use ($relation, $table, $value) {
                     $relatedQuery->selectRaw('1')
                         ->from($relation['table'])
                         ->whereColumn(
                             $relation['table'] . '.' . $relation['remote_key'],
                             $table . '.' . $relation['local_key']
                         )
                         ->where($relation['table'] . '.' . $relation['column'], 'like', '%' . $value . '%');
                 });
             } elseif (in_array($field['type'], ['date', 'month'], true)) {
                 $column = $table . '.' . $field['column'];
                 if ($field['type'] === 'date') {
                     $q->whereDate($column, $field['operator'], $value);
                 } else {
                     $q->where($column, $field['operator'], $value);
                 }
             } else {
                 $q->where($table . '.' . $field['column'], $value);
             }
         }
     }

     $rows = $q->orderByDesc($table . '.id')
         ->paginate(12)
         ->withQueryString();

     // Penanda "sudah/belum ditagih" untuk daftar pesanan. Satu query agregat
     // agar tidak menimbulkan N+1 saat tabel dirender.
     $invoicedOrderIds = $module === 'orders'
         ? DB::table('invoices')->whereIn('order_id', $rows->pluck('id'))->where('status', '<>', 'Dibatalkan')->pluck('order_id')->flip()
         : collect();

     return view('modules.index', compact(
         'module',
         'd',
         'rows',
         'search',
         'filterFields',
         'filters',
         'invoicedOrderIds'
     ));
 }
 public function create(string $module)
 {
     $d = $this->definition($module, 'write');
     abort_if(auth()->user()->role === 'staff', 403);
     $this->ensureMaker($d);
     $this->ensureAction($module, 'create');

     // Form payroll lama tidak dipakai lagi; satu-satunya form adalah
     // /penggajian/buat yang memakai komponen tunjangan/insentif/potongan.
     if ($module === 'payrolls') {
         return redirect()->route('tim1.payroll.create');
     }

     // Utang Uang/Barang dibuat dari satu form terpadu di /utang/buat agar
     // nomor otomatis, validasi, dan pemilihan jenis hanya ada di satu tempat.
     if (in_array($module, ['money_debts', 'goods_debts'], true)) {
         return redirect()->route('debts.create', ['jenis' => $module]);
     }

     if ($module === 'orders') {
         return $this->orderForm($d, null);
     }

     $row = null;
     $relations = $this->relationOptions($d);
     // Auto-generate nomor untuk modul yang mendukung penomoran otomatis
     $defaults = [];
     if ($module === 'clients') {
         $defaults['client_code'] = $this->generateClientCode();
     } else {
         $autoNumber = $this->generateNumber($module);
         if ($autoNumber) {
             $defaults[$this->numberField($module)] = $autoNumber;
         }
     }
     // Teks bantuan sisa tagihan hanya relevan untuk form Pembayaran.
     $invoiceBalances = $module === 'payments' ? $this->invoiceBalances() : [];

     return view('modules.form', compact('module', 'd', 'row', 'relations', 'defaults', 'invoiceBalances'));
 }

 public function store(Request $r, string $module)
 {
     $d = $this->definition($module, 'write');
     abort_if(auth()->user()->role === 'staff', 403);
     $this->ensureMaker($d);
     $this->ensureAction($module, 'create');

     // Tidak ada jalur tulis payroll kedua: pembuatan gaji lewat /penggajian.
     abort_if($module === 'payrolls', 403, 'Pembuatan gaji dilakukan melalui menu Penggajian.');

     if ($module === 'orders') {
         return $this->storeOrder($r, $d);
     }

     if ($module === 'clients') {
         return $this->storeClient($r, $d);
     }

     $accountPassword = null;
     if ($module === 'employees' && auth()->user()->hasRole(['hr', 'super_admin'])) {
         $accountPassword = $r->validate([
             'account_password' => ['nullable', 'string', 'min:12'],
         ])['account_password'] ?? null;
     }

     $data = $this->prepareData($module, $this->validated($r, $d));
     $data = $this->applyWorkflowDefaults($d, $data);
     // Jika nomor belum diisi, generate otomatis sebelum simpan (failsafe)
     $numField = $this->numberField($module);
     if ($numField && empty($data[$numField])) {
         $data[$numField] = $this->generateNumber($module);
     }
if (! empty($d['track_actors'])) {
         $data['requested_by'] = auth()->id();
     }
     if ($module === 'money_debts') {
         $data['remaining_amount'] = round((float) $data['principal'], 2);
     }
     if ($module === 'goods_debts') {
         $data['remaining_amount'] = round((float) $data['total_value'], 2);
     }
     if ($module === 'payments') {
         $this->assertPaymentWithinOutstanding((int) $data['invoice_id'], (float) $data['amount'], null, (string) ($data['payment_type'] ?? 'Cicilan'));
         $data['recorded_by'] = auth()->id();
         $data['payment_type'] = $data['payment_type'] ?? 'Cicilan';
         $data['is_dp'] = ($data['payment_type'] === 'DP');
     }

     $id = null;
     $attempts = $numField ? 3 : 1;
     for ($attempt = 1; $attempt <= $attempts; $attempt++) {
         try {
             $id = DB::table($d['table'])->insertGetId($data + ['created_at' => now(), 'updated_at' => now()]);
             break;
         } catch (UniqueConstraintViolationException $e) {
             // Nomor otomatis dapat bentrok bila dua permintaan dibuat bersamaan:
             // buat nomor baru lalu coba lagi. Error lain tetap dilempar.
             if (! $numField || $attempt === $attempts) {
                 throw $e;
             }
             $data[$numField] = $this->generateNumber($module);
         }
     }
     $this->audit($module, 'created', $id, null, $data);

     if ($module === 'activities' && ! empty($data['order_id'])) {
         $this->syncOrderFromActivity((int) $data['order_id'], (string) $data['status'], (int) $data['progress']);
     }

     if ($module === 'payments') {
         $this->recalcInvoice((int) $data['invoice_id']);
     }

     if ($module === 'invoices') {
         $this->recalcInvoice((int) $id);
     }

     $credentials = null;
     $accountFailed = false;

     if ($module === 'employees' && auth()->user()->hasRole(['hr', 'super_admin'])) {
         $employee = Employee::find($id);

         if ($employee && $employee->employment_status !== 'Nonaktif' && ! $employee->user()->exists()) {
             try {
                 $credentials = app(EmployeeAccountService::class)->createFor($employee, $accountPassword);
             } catch (\Throwable $e) {
                 report($e);
                 $accountFailed = true;
             }
         }
     }

     $message = $d['singular'] . ' berhasil ditambahkan.';
     if ($credentials) {
         $message .= ' Akun login karyawan juga dibuat; catat kredensial yang ditampilkan.';
     } elseif ($accountFailed) {
         $message .= ' Namun akun login gagal dibuat; hubungi Super Admin.';
     }

     // Utang Uang/Barang kini hanya punya satu halaman daftar: Pusat Utang.
     // Redirect langsung ke sana agar tidak ada lompatan ganda lewat modules.index.
     $redirectRoute = in_array($module, ['money_debts', 'goods_debts'], true)
         ? route('debts.index', ['jenis' => $module])
         : route('modules.index', $module);
     $redirect = redirect($redirectRoute)->with('success', $message);

     if ($credentials) {
         $redirect->with('generated_credentials', [$credentials]);
     }

     return $redirect;
 }

 public function edit(string $module, int $id)
 {
     $d = $this->definition($module, 'write');
     abort_if($module === 'attendances', 403, 'Gunakan halaman absensi untuk tindakan yang tercatat.');
     // Staff hanya boleh membuka form edit untuk aktivitas miliknya sendiri.
     abort_if(auth()->user()->role === 'staff' && $module !== 'activities', 403);
     $this->ensureMaker($d);
     $this->ensureAction($module, 'update');

     $row = $this->scopedQuery($module, $d)->where('id', $id)->first();
     abort_unless($row, 404);

     // Tautan lama ke form ubah gaji dialihkan ke halaman rincian Tim 1.
     // Dialihkan sebelum pemeriksaan status agar tautan lama tetap sampai ke
     // halaman yang benar, bukan berhenti pada 403.
     if ($module === 'payrolls') {
         return redirect()->route('tim1.payroll.items.edit', $id);
     }

     $this->ensureEditable($d, $row);

     if ($module === 'orders') {
         return $this->orderForm($d, $row);
     }

     $relations = $this->relationOptions($d);

     // Teks bantuan sisa tagihan hanya relevan untuk form Pembayaran.
     // Saat mengubah pembayaran, transaksi ini dikecualikan dari "terbayar"
     // agar "Sisa" = batas maksimum yang masih boleh disimpan (sama dengan
     // pemeriksaan assertPaymentWithinOutstanding()).
     $invoiceBalances = $module === 'payments' ? $this->invoiceBalances($id) : [];

     return view('modules.form', compact('module', 'd', 'row', 'relations', 'invoiceBalances'));
 }

 public function update(Request $r, string $module, int $id)
 {
     $d = $this->definition($module, 'write');
     abort_if($module === 'attendances', 403, 'Gunakan halaman absensi untuk tindakan yang tercatat.');
     // Staff hanya boleh memperbarui aktivitas miliknya sendiri.
     abort_if(auth()->user()->role === 'staff' && $module !== 'activities', 403);
     $this->ensureMaker($d);

     // Tidak ada jalur tulis payroll kedua: semua perubahan lewat /penggajian.
     abort_if($module === 'payrolls', 403, 'Perubahan gaji dilakukan melalui menu Penggajian.');
     $this->ensureAction($module, 'update');

     $before = $this->scopedQuery($module, $d)->where('id', $id)->first();
     abort_unless($before, 404);
     $this->ensureEditable($d, $before);

     if ($module === 'orders') {
         return $this->updateOrder($r, $d, $id, $before);
     }

     if ($module === 'clients') {
         // Kode klien otomatis & tidak dapat diubah.
         return $this->updateClient($r, $d, $id, $before);
     }

     if ($module === 'partners') {
         return $this->updatePartner($r, $d, $id, $before);
     }

     if (auth()->user()->role === 'staff') {
         // Staff hanya boleh mengubah progres & status; field lain diabaikan.
         $data = $this->activityProgressData($r, $d);
     } else {
         $data = $this->prepareData($module, $this->validated($r, $d, $id));
         $data = $this->applyWorkflowDefaults($d, $data, $before);
     }

     if (isset($data['file_path']) && $before->file_path) {
         $data['_old_file'] = $before->file_path;
     }
     $oldFile = $data['_old_file'] ?? null;
     unset($data['_old_file']);

     if ($module === 'payments') {
         $this->assertPaymentWithinOutstanding((int) $data['invoice_id'], (float) $data['amount'], $id, (string) ($data['payment_type'] ?? 'Cicilan'));
         $data['recorded_by'] = auth()->id();
         $data['payment_type'] = $data['payment_type'] ?? 'Cicilan';
         $data['is_dp'] = ($data['payment_type'] === 'DP');
     }

     DB::table($d['table'])->where('id', $id)->update($data + ['updated_at' => now()]);
     $this->audit($module, 'updated', $id, (array) $before, $data);

     if ($module === 'activities' && ! empty($before->order_id)) {
         $this->syncOrderFromActivity(
             (int) $before->order_id,
             (string) ($data['status'] ?? $before->status),
             (int) ($data['progress'] ?? $before->progress)
         );
     }

     if ($module === 'employees') {
         $user = User::where('employee_id', $id)->first();
         if ($user) {
             $userUpdates = [];
             if (($data['employment_status'] ?? null) === 'Nonaktif' && $user->is_active) {
                 $userUpdates['is_active'] = false;
                 DB::table('sessions')->where('user_id', $user->id)->delete();
             }
             if (! empty($data['name']) && $data['name'] !== $user->name) {
                 $userUpdates['name'] = $data['name'];
             }
             if (! empty($data['email']) && $data['email'] !== $user->email && ! User::where('email', $data['email'])->where('id', '!=', $user->id)->exists()) {
                 $userUpdates['email'] = $data['email'];
             }
             if ($userUpdates !== []) {
                 $user->update($userUpdates);
                 $this->audit('users', 'employee_sync', $user->id, (array) $user->getOriginal(), $userUpdates);
             }
         }
     }

     if ($oldFile) {
         Storage::disk('local')->delete($oldFile);
     }

     if ($module === 'payments') {
         $oldInvoice = isset($before->invoice_id) ? (int) $before->invoice_id : null;
         if ($oldInvoice && $oldInvoice !== (int) $data['invoice_id']) {
             $this->recalcInvoice($oldInvoice);
         }
         $this->recalcInvoice((int) $data['invoice_id']);
     }

     if ($module === 'invoices') {
         $this->recalcInvoice($id);
     }

     $redirectRoute = in_array($module, ['money_debts', 'goods_debts'], true)
         ? route('debts.index', ['jenis' => $module])
         : route('modules.index', $module);

     return redirect($redirectRoute)->with('success', $d['singular'] . ' berhasil diperbarui.');
 }

 public function editProgress(int $id)
 {
     $d = $this->definition('activities');
     $this->ensureAction('activities', 'update');
     $row = $this->scopedQuery('activities', $d)->where('id', $id)->first();
     abort_unless($row, 404);

     $statusField = collect($d['fields'])->firstWhere('name', 'status');
     $statusOptions = $statusField['options'] ?? [];

     return view('modules.progress', compact('d', 'row', 'statusOptions'));
 }

 public function updateProgress(Request $r, int $id)
 {
     $d = $this->definition('activities');
     $this->ensureAction('activities', 'update');
     $before = $this->scopedQuery('activities', $d)->where('id', $id)->first();
     abort_unless($before, 404);

     $validated = $this->activityProgressData($r, $d);

     DB::table('activities')->where('id', $id)->update([
         'progress' => $validated['progress'],
         'status' => $validated['status'],
         'updated_at' => now(),
     ]);

     $this->audit('activities', 'progress_updated', $id, [
         'progress' => $before->progress,
         'status' => $before->status,
     ], [
         'progress' => $validated['progress'],
         'status' => $validated['status'],
     ]);

     if (! empty($before->order_id)) {
         $this->syncOrderFromActivity((int) $before->order_id, (string) $validated['status'], (int) $validated['progress']);
     }

     return redirect()->route('modules.index', 'activities')
         ->with('success', 'Progres aktivitas berhasil diperbarui.');
 }

 public function submit(Request $r, string $module, int $id)
 {
     // Payroll hanya punya satu alur bisnis: Tim 1 (PayrollService).
     // Rute lama tetap hidup sebagai adaptor agar tautan/form lama tidak rusak.
     if ($module === 'payrolls') {
         return app(\App\Http\Controllers\Tim1\PayrollController::class)
             ->submit($r, \App\Models\Payroll::findOrFail($id));
     }

     $d = $this->definition($module);
     $w = $this->workflow($d);
     abort_unless($w && $w['pending_status'], 403, 'Modul ini tidak menggunakan tahap pengajuan.');
     abort_unless(auth()->user()->hasRole($w['maker_roles']), 403, 'Anda tidak berwenang mengajukan data ini.');
     $this->ensureAction($module, 'submit');

     $row = $this->scopedQuery($module, $d)->where('id', $id)->first();
     abort_unless($row, 404);
     abort_unless($row->status === $w['draft_status'], 409, 'Hanya data berstatus ' . $w['draft_status'] . ' yang dapat diajukan.');

     DB::table($d['table'])->where('id', $id)->update(['status' => $w['pending_status'], 'updated_at' => now()]);
     $this->audit($module, 'submitted', $id, (array) $row, ['status' => $w['pending_status']]);
     if ($module === 'orders') {
         $this->syncActivitiesForOrder($id, (string) $w['pending_status'], (int) ($row->progress ?? 0));
     }

     return back()->with('success', $d['singular'] . ' berhasil diajukan untuk persetujuan.');
 }

 public function approve(Request $r, string $module, int $id)
 {
     if ($module === 'payrolls') {
         return app(\App\Http\Controllers\Tim1\PayrollController::class)
             ->approve($r, \App\Models\Payroll::findOrFail($id));
     }

     $d = $this->definition($module);
     $w = $this->workflow($d);
     abort_unless($w, 403);
     abort_unless(auth()->user()->hasRole($w['checker_roles']), 403, 'Anda tidak berwenang menyetujui data ini.');
     $this->ensureAction($module, 'approve');

     $row = $this->scopedQuery($module, $d)->where('id', $id)->first();
     abort_unless($row, 404);

     $from = $w['pending_status'] ? [$w['pending_status']] : [$w['draft_status']];
     abort_unless(in_array($row->status, $from, true), 409, 'Data tidak berada pada tahap yang dapat disetujui.');

     $payload = ['status' => $w['approved_status'], 'updated_at' => now()];
     $after = ['status' => $w['approved_status']];
     if (! empty($d['approval_columns'])) {
         $payload['approved_by'] = auth()->id();
         $payload['approved_at'] = now();
         $after['approved_by'] = $payload['approved_by'];
         $after['approved_at'] = $payload['approved_at']->toDateTimeString();
     }
     DB::transaction(function () use ($d, $module, $id, $row, $payload, $after): void {
         DB::table($d['table'])->where('id', $id)->update($payload);
         $this->audit($module, 'approved', $id, (array) $row, $after);
         if ($module === 'orders') {
             $this->syncActivitiesForOrder($id, (string) $w['approved_status'], (int) ($row->progress ?? 0));
         }
         if (! empty($d['debt_workflow']) && ($row->obligation_status ?? null) === 'Diutang' && empty($row->debt_id)) {
             $this->createDebtFromExpense($row, $id);
         }
     });

     return back()->with('success', $d['singular'] . ' berhasil disetujui.');
 }

 public function pay(Request $r, string $module, int $id)
 {
     // Payroll hanya punya satu alur bisnis: Tim 1 (PayrollService).
     if ($module === 'payrolls') {
         return app(\App\Http\Controllers\Tim1\PayrollController::class)
             ->pay($r, \App\Models\Payroll::findOrFail($id));
     }

     $d = $this->definition($module);
     $w = $this->workflow($d);
     abort_unless($w, 403);
     abort_unless(auth()->user()->hasRole($w['checker_roles']), 403, 'Anda tidak berwenang menandai pembayaran.');
     $this->ensureAction($module, 'pay');

     $row = $this->scopedQuery($module, $d)->where('id', $id)->first();
     abort_unless($row, 404);
     $payableStatuses = $module === 'payrolls'
         ? array_values(array_unique(array_filter(array_merge([$w['approved_status']], config('tim1.payroll.legacy_approved_statuses', ['Disetujui'])))))
         : [$w['approved_status']];
     abort_unless(in_array($row->status, $payableStatuses, true), 409, 'Data harus berstatus ' . $w['approved_status'] . ' sebelum dibayar.');

     $data = ['status' => $w['paid_status'], 'updated_at' => now()];
     $audit = ['status' => $w['paid_status']];
     if (($w['set_paid_at'] ?? false) || ! empty($d['payment_columns'])) {
         $data['paid_at'] = now()->toDateString();
     }
     if (! empty($d['payment_columns'])) {
         $payment = $r->validate([
             'payment_method' => ['nullable', 'string', 'max:30'],
             'paid_account' => ['nullable', 'string', 'max:120'],
             'payment_reference' => ['nullable', 'string', 'max:120'],
             'payment_note' => ['nullable', 'string', 'max:1500'],
         ]);
         foreach (['payment_method', 'paid_account', 'payment_reference', 'payment_note'] as $field) {
             if (array_key_exists($field, $payment) && $payment[$field] !== null) {
                 $data[$field] = $payment[$field];
                 $audit[$field] = $payment[$field];
             }
         }
         $data['paid_by'] = auth()->id();
         $data['payment_status'] = 'Dibayar';
         $audit['paid_by'] = $data['paid_by'];
         $audit['payment_status'] = 'Dibayar';
     }
     if (isset($data['paid_at'])) {
         $audit['paid_at'] = $data['paid_at'];
     }
     DB::transaction(function () use ($d, $module, $id, $row, $data, $audit): void {
         DB::table($d['table'])->where('id', $id)->update($data);
         $this->audit($module, 'paid', $id, (array) $row, $audit);
         if ($module === 'orders') {
             $this->syncActivitiesForOrder($id, (string) $w['paid_status'], (int) ($row->progress ?? 0));
         }
         if (! empty($d['debt_workflow']) && ! empty($row->debt_id)) {
             $this->recordDebtPaymentFromExpense($row, $data);
         }
     });

     return back()->with('success', $d['singular'] . ' ditandai sebagai ' . $w['paid_status'] . '.');
 }

 private function createDebtFromExpense(object $row, int $expenseId): void
 {
     $isGoods = ! empty($row->item_name);
     $module = $isGoods ? 'goods_debts' : 'money_debts';
     $common = [
         'debt_number' => $this->generateNumber($module),
         'requested_by' => $row->requested_by ?: auth()->id(),
         'due_date' => null,
         'created_at' => now(),
         'updated_at' => now(),
     ];
     if ($isGoods) {
         $data = $common + [
             'supplier' => $row->recipient,
             'item_name' => $row->item_name,
             'specification' => mb_substr((string) $row->description, 0, 180),
             'quantity' => 1,
             'unit_price' => $row->amount,
             'total_value' => $row->amount,
             'received_date' => $row->expense_date,
             'paid_amount' => 0,
             'remaining_amount' => $row->amount,
             'receipt_status' => 'Diterima',
             'payment_status' => 'Belum Dibayar',
         ];
     } else {
         $data = $common + [
             'creditor' => $row->recipient,
             'principal' => $row->amount,
             'transaction_date' => $row->expense_date,
             'purpose' => $row->description,
             'paid_amount' => 0,
             'remaining_amount' => $row->amount,
             'status' => 'Belum Dibayar',
         ];
     }
     $debtId = DB::table($module)->insertGetId($data);
     DB::table('expenses')->where('id', $expenseId)->update([
         'debt_module' => $module,
         'debt_id' => $debtId,
         'updated_at' => now(),
     ]);
     $this->audit($module, 'created_from_expense', $debtId, null, $data);
 }

 private function recordDebtPaymentFromExpense(object $row, array $payment): void
 {
     $module = $row->debt_module === 'goods_debts' ? 'goods_debts' : 'money_debts';

     // Sama seperti pembayaran manual, seluruh aturan saldo/status/audit kini
     // ada di DebtPaymentService. Bedanya hanya source: jalur ini otomatis
     // dari persetujuan pengeluaran dan nominal dibatasi sisa utang.
     app(DebtPaymentService::class)->record($module, (int) $row->debt_id, [
         'amount' => (float) $row->amount,
         'payment_date' => $payment['paid_at'] ?? now()->toDateString(),
         'method' => $payment['payment_method'] ?? 'Transfer',
         'reference' => $payment['payment_reference'] ?? null,
         'note' => $payment['payment_note'] ?? null,
         'recorded_by' => auth()->id(),
     ], [
         'strict' => false,
         'source' => 'expense',
         'audit_module' => $module,
     ]);
 }

 public function cancel(Request $r, string $module, int $id)
 {
     $d = $this->definition($module);
     $w = $this->workflow($d);
     abort_unless($w, 403);
     abort_unless(auth()->user()->hasRole($w['checker_roles']), 403, 'Anda tidak berwenang membatalkan data ini.');
     $this->ensureAction($module, 'cancel');
     abort_unless(! empty($d['cancelable_statuses']), 403, 'Modul ini tidak mendukung pembatalan.');
     $validated = $r->validate(['reason' => ['required', 'string', 'max:1000']]);

     $row = $this->scopedQuery($module, $d)->where('id', $id)->first();
     abort_unless($row, 404);
     abort_unless(in_array($row->status, $d['cancelable_statuses'], true), 409, 'Data belum dapat dibatalkan.');

     $after = ['status' => 'Dibatalkan'];
     if (! empty($d['payment_columns'])) {
         $after['payment_status'] = 'Dibatalkan';
     }
     $debtModule = $row->debt_module ?? null;
     $debtId = $row->debt_id ?? null;

     DB::transaction(function () use ($d, $module, $id, $row, $after, $validated, $debtModule, $debtId): void {
         DB::table($d['table'])->where('id', $id)->update($after + ['updated_at' => now()]);
         $this->audit($module, 'cancelled', $id, (array) $row, $after + ['reason' => $validated['reason']]);
         if ($module === 'orders') {
             $this->syncActivitiesForOrder($id, 'Dibatalkan', (int) ($row->progress ?? 0));
         }

         if ($debtModule && $debtId) {
             $column = $debtModule === 'goods_debts' ? 'payment_status' : 'status';
             DB::table($debtModule)->where('id', $debtId)->update([$column => 'Dibatalkan', 'updated_at' => now()]);
             $this->audit($debtModule, 'cancelled_from_expense', $debtId, null, [
                 $column => 'Dibatalkan',
                 'reason' => $validated['reason'],
             ]);
         }
     });

     return back()->with('success', $d['singular'] . ' dibatalkan. Riwayat transaksi tetap tersimpan.');
 }

 public function returnToDraft(Request $r, string $module, int $id)
 {
     // Payroll hanya punya satu alur bisnis: Tim 1 (PayrollService).
     if ($module === 'payrolls') {
         return app(\App\Http\Controllers\Tim1\PayrollController::class)
             ->returnToDraft($r, \App\Models\Payroll::findOrFail($id));
     }

     $d = $this->definition($module);
     $w = $this->workflow($d);
     abort_unless($w, 403);
     if ($module === 'payrolls') {
         abort_unless(auth()->user()->hasRole(config('tim1.payroll.approver_roles', ['director'])), 403, 'Hanya Direktur yang dapat mengembalikan slip gaji ke Draft.');
     } else {
         abort_unless(auth()->user()->hasRole($w['checker_roles']), 403, 'Anda tidak berwenang mengembalikan data ini.');
         $this->ensureAction($module, 'return');
     }

     $validated = $r->validate(['reason' => ['required', 'string', 'max:1000']]);

     $row = $this->scopedQuery($module, $d)->where('id', $id)->first();
     abort_unless($row, 404);
     $returnable = $module === 'payrolls'
         ? array_values(array_unique(array_filter(array_merge([$w['pending_status'], $w['approved_status']], config('tim1.payroll.legacy_approved_statuses', ['Disetujui'])))))
         : array_values(array_filter([$w['pending_status'], $w['approved_status']]));
     abort_unless(in_array($row->status, $returnable, true), 409, 'Data belum dapat dikembalikan ke Draft.');

     DB::table($d['table'])->where('id', $id)->update(['status' => $w['draft_status'], 'updated_at' => now()]);
     $this->audit($module, 'returned', $id, (array) $row, ['status' => $w['draft_status'], 'reason' => $validated['reason']]);
     if ($module === 'orders') {
         $this->syncActivitiesForOrder($id, (string) $w['draft_status'], (int) ($row->progress ?? 0));
     }

     return back()->with('success', $d['singular'] . ' dikembalikan ke Draft untuk diperbaiki.');
 }

public function destroy(string $module,int $id){$d=$this->definition($module,'delete');abort_if($module==='attendances',403,'Gunakan halaman absensi untuk tindakan yang tercatat.');abort_if(auth()->user()->role==='staff',403);$this->ensureAction($module,'delete');abort_if(in_array($module,['payrolls','invoices','expenses','money_debts','goods_debts']),403,'Catatan keuangan tidak dihapus; lakukan koreksi melalui status atau prosedur pembatalan.');$before=$this->scopedQuery($module,$d)->where('id',$id)->first();abort_unless($before,404);try{DB::table($d['table'])->where('id',$id)->delete();if(!empty($before->file_path))Storage::disk('local')->delete($before->file_path);$this->audit($module,'deleted',$id,(array)$before,null);if($module==='payments' && !empty($before->invoice_id))$this->recalcInvoice((int)$before->invoice_id);}catch(\Throwable $e){return back()->with('error','Data tidak dapat dihapus karena masih digunakan oleh data lain.');}return back()->with('success',$d['singular'].' berhasil dihapus.');}
 private function validated(Request $r,array $d,?int $id=null):array
 {
     $workflowFields = isset($d['workflow']) ? ['status', 'paid_at'] : [];
     $rules = [];
     foreach ($d['fields'] as $f) {
         if (($f['calculated'] ?? false) === true) {
             continue;
         }
         if (in_array($f['name'], $workflowFields, true)) {
             continue;
         }
         $rule = $f['rules'];
         if (str_contains($rule, 'unique:') && $id) {
             $rule = preg_replace('/unique:([^,]+),([^|]+)/', 'unique:$1,$2,' . $id . ',id', $rule);
         }
         $rules[$f['name']] = $rule;
     }

     // Satu karyawan hanya boleh memiliki satu catatan gaji per periode.
     if (($d['table'] ?? null) === 'payrolls') {
         $uniquePeriod = Rule::unique('payrolls', 'payroll_period')
             ->where(fn ($query) => $query->where('employee_id', $r->input('employee_id')));
         if ($id) {
             $uniquePeriod->ignore($id);
         }
         $rules['payroll_period'] = ['required', 'date_format:Y-m', $uniquePeriod];

         // Cegah salah ketik tahun (misalnya 2006 untuk 2026).
         $yearFrom = now()->year - 2;
         $yearTo = now()->year + 2;
         $rules['payroll_period'][] = function (string $attribute, mixed $value, callable $fail) use ($yearFrom, $yearTo): void {
             if (is_string($value) && preg_match('/^(\d{4})-\d{2}$/', $value, $matches)) {
                 $year = (int) $matches[1];
                 if ($year < $yearFrom || $year > $yearTo) {
                     $fail("Periode gaji harus berada dalam rentang tahun {$yearFrom}–{$yearTo}.");
                 }
             }
         };
     }

     return Validator::make($r->all(), $rules, [
         'payroll_period.unique' => 'Gaji untuk karyawan dan periode ini sudah tercatat. Ubah data yang ada atau pilih periode lain.',
     ])->validate();
 }
 private function activityProgressData(Request $r, array $d): array
 {
     $statusField = collect($d['fields'])->firstWhere('name', 'status');
     $statusOptions = $statusField['options'] ?? [];

     $normalized = $this->normalizeActivityProgress($r->input('progress'), $r->input('status'));

     return Validator::make($normalized, [
         'progress' => ['required', 'integer', 'min:0', 'max:100'],
         'status' => ['required', Rule::in($statusOptions)],
     ])->validate();
 }
 /**
  * Samakan progres dan status aktivitas agar tidak ada kombinasi mustahil
  * seperti "80% tapi Belum Dimulai" atau "100% tapi Proses".
  * Dipakai baik oleh jalur staff (Ubah Progres) maupun jalur form lengkap.
  */
 private function normalizeActivityProgress(mixed $progress, mixed $status): array
 {
     $status = (string) $status;
     $value = is_numeric($progress) ? (int) $progress : $progress;

     if (is_int($value)) {
         if ($value >= 100) {
             $value = 100;
             $status = 'Selesai';
         } elseif ($status === 'Selesai') {
             $value = 100;
         } elseif ($value <= 0) {
             $value = 0;
             if (! in_array($status, ['Belum Dimulai', 'Tertunda'], true)) {
                 $status = 'Belum Dimulai';
             }
         } elseif ($status === 'Belum Dimulai') {
             $value = 0;
         }
     }

     return ['progress' => $value, 'status' => $status];
 }

 public function storeClient(Request $r, array $d): \Illuminate\Http\RedirectResponse
 {
     $data = $this->validated($r, $d);
     unset($data['client_code']); // kode otomatis, tidak dari input pengguna
     $now = now();

     $id = null;
     $this->withAdvisoryLock('simlji_client_code', function () use ($data, $now, &$id) {
         $id = DB::transaction(function () use ($data, $now) {
             $attempts = 0;
             while (true) {
                 $code = $this->generateClientCode();
                 try {
                     return DB::table('clients')->insertGetId($data + ['client_code' => $code, 'created_at' => $now, 'updated_at' => $now]);
                 } catch (\Illuminate\Database\QueryException $e) {
                     if (++$attempts >= 5 || ! str_contains($e->getMessage(), 'client_code')) {
                         throw $e;
                     }
                     // race: coba lagi dengan nomor berikutnya
                 }
             }
         });
     });

     $this->audit('clients', 'created', (int) $id, null, $data + ['client_code' => DB::table('clients')->where('id', $id)->value('client_code')]);

     return redirect()->route('modules.index', 'clients')->with('success', $d['singular'] . ' berhasil ditambahkan. Kode klien dibuat otomatis.');
 }

 public function updateClient(Request $r, array $d, int $id, object $before): \Illuminate\Http\RedirectResponse
 {
     $data = $this->validated($r, $d, $id);
     unset($data['client_code']); // tidak dapat diubah
     $data = $this->prepareData('clients', $data);

     DB::table('clients')->where('id', $id)->update($data + ['updated_at' => now()]);
     $this->audit('clients', 'updated', $id, (array) $before, $data);

     return redirect()->route('modules.index', 'clients')->with('success', $d['singular'] . ' berhasil diperbarui.');
 }

 private function generateClientCode(): string
 {
     $year = now()->format('Y');
     $prefix = 'CL-' . $year . '-';
     $max = 0;
     $codes = DB::table('clients')->where('client_code', 'like', $prefix . '%')->pluck('client_code');
     foreach ($codes as $c) {
         $suffix = substr((string) $c, strlen($prefix));
         if (is_numeric($suffix)) {
             $max = max($max, (int) $suffix);
         }
     }
     return $prefix . str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
 }

 private function withAdvisoryLock(string $name, callable $callback)
 {
     // Advisory lock MySQL; aman untuk dua user menyimpan bersamaan.
     // SQLite/DB lain: tidak ada named lock; andalkan transaksi + `unique` + retry.
     $isMysql = DB::getDriverName() === 'mysql';
     if (! $isMysql) {
         return $callback();
     }

     try {
         DB::statement('SELECT GET_LOCK(?, 10)', [$name]);
         return $callback();
     } finally {
         try {
             DB::statement('SELECT RELEASE_LOCK(?)', [$name]);
         } catch (\Throwable $e) {
             // abaikan gagal release
         }
     }
 }

 /**
  * Form pesanan multi-produk (order_items).
  */
 private function orderForm(array $d, ?object $row): \Illuminate\View\View
 {
     $relations = $this->relationOptions($d);
     $products = DB::table('products')->orderBy('name')->get(['id', 'product_code', 'name', 'unit', 'price', 'status']);

     if ($row) {
         $items = DB::table('order_items')->where('order_id', $row->id)->orderBy('id')->get()
             ->map(fn ($i) => (array) $i)->all();
     } else {
         $items = [];
     }
     $items = old('items', $items);
     $items = array_values(array_map(fn ($i) => (array) $i, $items));

     return view('modules.order-form', [
         'module' => 'orders',
         'd' => $d,
         'row' => $row,
         'relations' => $relations,
         'products' => $products,
         'partners' => DB::table('partners')->where('status', 'Aktif')->orderBy('name')->get(['id', 'name']),
         'items' => $items,
         'defaults' => ['order_number' => $row->order_number ?? $this->generateNumber('orders')],
     ]);
 }

 public function storeOrder(Request $r, array $d): \Illuminate\Http\RedirectResponse
 {
     $data = $this->validatedOrder($r, null);
     $id = DB::transaction(function () use ($data) {
         $orderId = DB::table('orders')->insertGetId($this->orderColumns($data) + ['created_at' => now(), 'updated_at' => now()]);
         $this->syncOrderItems($orderId, $data['items']);
         $this->recordOrderStatus($orderId, null, $data['status'], $data['progress'], $data['status_note'], null);
         return $orderId;
     });
     $this->audit('orders', 'created', $id, null, $data);

     return redirect()->route('modules.index', 'orders')->with('success', $d['singular'] . ' berhasil ditambahkan.');
 }

 public function updateOrder(Request $r, array $d, int $id, object $before): \Illuminate\Http\RedirectResponse
 {
     $data = $this->validatedOrder($r, $id);
     $oldStatus = (string) ($before->status ?? '');
     $oldProgress = (int) ($before->progress ?? 0);
     DB::transaction(function () use ($data, $id, $oldStatus, $oldProgress) {
         DB::table('orders')->where('id', $id)->update($this->orderColumns($data) + ['updated_at' => now()]);
         DB::table('order_items')->where('order_id', $id)->delete();
         $this->syncOrderItems($id, $data['items']);
         // Catat perubahan status & progres.
         if ($oldStatus !== $data['status'] || $oldProgress !== $data['progress']) {
             $this->recordOrderStatus($id, $oldStatus, $data['status'], $data['progress'], $data['status_note'], $oldStatus !== $data['status'] ? 'status' : 'progress');
         }
         $this->syncActivitiesForOrder($id, (string) $data['status'], (int) ($data['progress'] ?? 0));
     });
     $this->audit('orders', 'updated', $id, (array) $before, $data);

     return redirect()->route('modules.index', 'orders')->with('success', $d['singular'] . ' berhasil diperbarui.');
 }

 /** Samakan status & progres aktivitas karyawan dengan status pesanan sumbernya. */
 private function syncActivitiesForOrder(int $orderId, string $orderStatus, int $progress): void
 {
     $map = [
         'Pesanan Baru' => 'Belum Dimulai',
         'Penawaran' => 'Belum Dimulai',
         'Menunggu' => 'Belum Dimulai',
         'Disetujui' => 'Belum Dimulai',
         'Diproses' => 'Proses',
         'Selesai' => 'Selesai',
         'Dibatalkan' => 'Tertunda',
     ];

     $activityStatus = $map[$orderStatus] ?? 'Belum Dimulai';
     $activityProgress = $orderStatus === 'Selesai'
         ? 100
         : max(0, min(100, $progress));

     DB::table('activities')->where('order_id', $orderId)->update([
         'status' => $activityStatus,
         'progress' => $activityProgress,
         'updated_at' => now(),
     ]);
 }

 /** Samakan status & progres pesanan dengan aktivitas karyawan yang diperbarui. */
 private function syncOrderFromActivity(int $orderId, string $activityStatus, int $progress): void
 {
     $map = [
         'Belum Dimulai' => 'Pesanan Baru',
         'Proses' => 'Diproses',
         'Selesai' => 'Selesai',
         'Tertunda' => 'Menunggu',
     ];

     $orderStatus = $map[$activityStatus] ?? 'Pesanan Baru';
     $orderProgress = $orderStatus === 'Selesai' ? 100 : max(0, min(100, $progress));
     $payload = ['status' => $orderStatus, 'progress' => $orderProgress, 'updated_at' => now()];

     if ($orderStatus === 'Selesai') {
         $current = DB::table('orders')->where('id', $orderId)->value('actual_end_date');
         $payload['actual_end_date'] = $current ?: now()->toDateString();
     }

     DB::table('orders')->where('id', $orderId)->update($payload);
     $this->syncActivitiesForOrder($orderId, $orderStatus, $orderProgress);
 }

 private function orderColumns(array $data): array
 {
     return [
         'order_number' => $data['order_number'],
         'client_id' => $data['client_id'],
         'order_date' => $data['order_date'],
         'partner_id' => $data['partner_id'] ?? null,
         'description' => $data['description'] ?? '',
         'quantity' => $data['quantity_total'],
         'unit_price' => $data['unit_price_effective'],
         'total_amount' => $data['total_amount'],
         'tax_amount' => $data['tax_amount'],
         'status' => $data['status'],
         'progress' => $data['progress'],
         'payment_scheme' => $data['payment_scheme'],
         'payment_terms' => $data['payment_terms'],
         'dp_amount' => $data['dp_amount'],
         'dp_percent' => $data['dp_percent'],
         'order_discount' => $data['order_discount'],
         'tax_rate' => $data['tax_rate'],
         'additional_fee' => $data['additional_fee'],
         'start_date' => $data['start_date'],
         'target_end_date' => $data['target_end_date'],
         'actual_end_date' => $data['actual_end_date'],
         'duration_days' => $this->orderDurationDays($data['start_date'] ?? null, $data['actual_end_date'] ?? null),
     ];
 }

 private function orderDurationDays(?string $start, ?string $end): ?int
 {
     if (! $start || ! $end) {
         return null;
     }
     return \Carbon\Carbon::parse($start)->startOfDay()->diffInDays(\Carbon\Carbon::parse($end)->startOfDay());
 }

 private function recordOrderStatus(int $orderId, ?string $from, string $to, int $progress, ?string $note, ?string $kind): void
 {
     DB::table('order_status_history')->insert([
         'order_id' => $orderId,
         'from_status' => $from,
         'to_status' => $to,
         'progress' => $progress,
         'note' => $note ? ($kind ? "[$kind] " : '') . $note : ($kind ? "[$kind]" : null),
         'changed_by' => auth()->id(),
         'changed_at' => now(),
         'created_at' => now(),
         'updated_at' => now(),
     ]);
 }

 private function syncOrderItems(int $orderId, array $items): void
 {
     $now = now();
     foreach ($items as $item) {
         DB::table('order_items')->insert([
             'order_id' => $orderId,
             'product_id' => $item['product_id'],
             'product_name' => $item['product_name'],
             'item_type' => $item['item_type'],
             'description' => $item['description'],
             'unit' => $item['unit'],
             'quantity' => $item['quantity'],
             'unit_price' => $item['unit_price'],
             'discount' => $item['discount'],
             'total' => $item['total'],
             'created_at' => $now,
             'updated_at' => $now,
         ]);
     }
 }

 private function validatedOrder(Request $r, ?int $id): array
 {
     $statuses = ['Pesanan Baru', 'Penawaran', 'Menunggu', 'Disetujui', 'Diproses', 'Selesai', 'Dibatalkan'];
     $unique = \Illuminate\Validation\Rule::unique('orders', 'order_number');
     if ($id) {
         $unique->ignore($id);
     }

     // Kompatibilitas single-produk lama: sintesis satu item bila `items` tidak dikirim.
     if (! $r->has('items') && $r->has('quantity') && $r->has('unit_price')) {
         $r->merge([
             'items' => [[
                 'product_name' => trim((string) $r->input('description', '')) !== '' ? $r->input('description') : 'Item pesanan',
                 'quantity' => $r->input('quantity'),
                 'unit_price' => $r->input('unit_price'),
             ]],
         ]);
     }

     $validated = $r->validate([
         'order_number' => ['nullable', 'string', 'max:50', $unique],
         'client_id' => ['required', 'exists:clients,id'],
         'order_date' => ['required', 'date'],
         'description' => ['nullable', 'string', 'max:2000'],
         'status' => ['required', \Illuminate\Validation\Rule::in($statuses)],
         'progress' => ['nullable', 'integer', 'min:0', 'max:100'],
         'payment_scheme' => ['nullable', \Illuminate\Validation\Rule::in(['Tunai', 'Kredit'])],
         'payment_terms' => ['nullable', 'string', 'max:100'],
         'dp_amount' => ['nullable', 'numeric', 'min:0'],
         'dp_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
         'order_discount' => ['nullable', 'numeric', 'min:0'],
         'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
         'additional_fee' => ['nullable', 'numeric', 'min:0'],
         'start_date' => ['nullable', 'date'],
         'target_end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
         'actual_end_date' => ['nullable', 'date'],
         'status_note' => ['nullable', 'string', 'max:1000'],
         'partner_id' => ['nullable', 'exists:partners,id'],
         'items' => ['required', 'array', 'min:1'],
         'items.*.product_id' => ['nullable', 'exists:products,id'],
         'items.*.product_name' => ['nullable', 'string', 'max:180'],
         'items.*.item_type' => ['nullable', \Illuminate\Validation\Rule::in(['Produk', 'Jasa'])],
         'items.*.description' => ['nullable', 'string', 'max:2000'],
         'items.*.unit' => ['nullable', 'string', 'max:30'],
         'items.*.quantity' => ['nullable', 'numeric', 'min:0'],
         'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
         'items.*.discount' => ['nullable', 'numeric', 'min:0'],
     ]);

     $products = DB::table('products')->get(['id', 'name', 'unit', 'price'])->keyBy('id');

     $items = collect($validated['items'])
         ->map(function ($item) use ($products) {
             $productId = isset($item['product_id']) && $item['product_id'] !== '' ? (int) $item['product_id'] : null;
             $name = trim((string) ($item['product_name'] ?? ''));
             $unit = trim((string) ($item['unit'] ?? ''));
             $qty = isset($item['quantity']) && is_numeric($item['quantity']) ? (float) $item['quantity'] : 0.0;
             $price = isset($item['unit_price']) && is_numeric($item['unit_price']) ? (float) $item['unit_price'] : 0.0;

             if ($productId && isset($products[$productId])) {
                 if ($name === '') {
                     $name = $products[$productId]->name;
                 }
                 if ($unit === '') {
                     $unit = (string) $products[$productId]->unit;
                 }
                 if (!isset($item['unit_price']) || $item['unit_price'] === '' || !is_numeric($item['unit_price'])) {
                     $price = (float) $products[$productId]->price;
                 }
             }

             $discount = isset($item['discount']) && is_numeric($item['discount']) ? (float) $item['discount'] : 0.0;
             $subtotal = max(round($qty * $price, 2) - round($discount, 2), 0);
             $itemType = in_array($item['item_type'] ?? 'Produk', ['Produk', 'Jasa'], true) ? ($item['item_type'] ?? 'Produk') : 'Produk';

             return [
                 'product_id' => $productId,
                 'product_name' => $name,
                 'item_type' => $itemType,
                 'description' => isset($item['description']) && trim((string) $item['description']) !== '' ? trim((string) $item['description']) : null,
                 'unit' => $unit !== '' ? $unit : null,
                 'quantity' => round($qty, 3),
                 'unit_price' => round($price, 2),
                 'discount' => round($discount, 2),
                 'total' => round($subtotal, 2),
             ];
         })
         ->filter(fn ($item) => $item['product_name'] !== '' || $item['product_id'] !== null || $item['quantity'] > 0 || $item['unit_price'] > 0)
         ->values();

     $nonEmpty = $items->filter(fn ($item) => $item['product_name'] !== '' || $item['product_id'] !== null);
     if ($nonEmpty->isEmpty()) {
         throw \Illuminate\Validation\ValidationException::withMessages([
             'items' => 'Minimal satu item produk wajib diisi.',
         ]);
     }
     $items = $nonEmpty->values();

     $itemsTotal = round($items->sum('total'), 2);
     $qtyTotal = round($items->sum('quantity'), 3);

     $orderDiscount = max((float) ($validated['order_discount'] ?? 0), 0);
     $taxRate = max((float) ($validated['tax_rate'] ?? 0), 0);
     $additionalFee = max((float) ($validated['additional_fee'] ?? 0), 0);

     $taxable = max($itemsTotal - $orderDiscount, 0);
     $taxAmount = round($taxable * $taxRate / 100, 2);
     $total = round($taxable + $taxAmount + $additionalFee, 2); // dihitung server; pengguna tidak mengetik total
     $effectiveUnitPrice = $qtyTotal > 0 ? round($itemsTotal / $qtyTotal, 2) : 0.0;

     $orderNumber = trim((string) ($validated['order_number'] ?? ''));
     if ($orderNumber === '') {
         $orderNumber = $this->generateNumber('orders');
     }

     $progress = isset($validated['progress']) ? max(0, min(100, (int) $validated['progress'])) : ($validated['status'] === 'Selesai' ? 100 : 0);
     if ($validated['status'] === 'Selesai') {
         $progress = 100;
     }

     // Tanggal selesai aktual terisi otomatis (hari ini) begitu status
     // menjadi Selesai, kecuali sudah diisi manual.
     $actualEndDate = $validated['actual_end_date'] ?? null;
     if ($validated['status'] === 'Selesai' && empty($actualEndDate)) {
         $actualEndDate = now()->toDateString();
     }

     return [
         'order_number' => $orderNumber,
         'client_id' => (int) $validated['client_id'],
         'order_date' => $validated['order_date'],
         'partner_id' => isset($validated['partner_id']) && $validated['partner_id'] !== '' ? (int) $validated['partner_id'] : null,
         'description' => $validated['description'] ?? '',
         'status' => $validated['status'],
         'progress' => $progress,
         'payment_scheme' => in_array($validated['payment_scheme'] ?? 'Tunai', ['Tunai', 'Kredit'], true) ? ($validated['payment_scheme'] ?? 'Tunai') : 'Tunai',
         'payment_terms' => $validated['payment_terms'] ?? null,
         'dp_amount' => round(max((float) ($validated['dp_amount'] ?? 0), 0), 2),
         'dp_percent' => round(max(min((float) ($validated['dp_percent'] ?? 0), 100), 0), 2),
         'order_discount' => round($orderDiscount, 2),
         'tax_rate' => round($taxRate, 2),
         'tax_amount' => $taxAmount,
         'additional_fee' => round($additionalFee, 2),
         'start_date' => $validated['start_date'] ?? null,
         'target_end_date' => $validated['target_end_date'] ?? null,
         'actual_end_date' => $actualEndDate,
         'status_note' => $validated['status_note'] ?? null,
         'items' => $items->all(),
         'quantity_total' => $qtyTotal,
         'unit_price_effective' => $effectiveUnitPrice,
         'subtotal' => $itemsTotal,
         'total_amount' => $total,
     ];
 }

 /**
  * Update mitra + catat perubahan status beserta tanggal, pengguna, alasan.
  */
 public function updatePartner(Request $r, array $d, int $id, object $before): \Illuminate\Http\RedirectResponse
 {
     $data = $this->prepareData('partners', $this->validated($r, $d, $id));
     $oldStatus = (string) ($before->status ?? '');
     $newStatus = (string) ($data['status'] ?? $oldStatus);
     $reason = $r->input('status_reason');

     DB::table('partners')->where('id', $id)->update($data + ['updated_at' => now()]);
     $this->audit('partners', 'updated', $id, (array) $before, $data);

     if ($oldStatus !== $newStatus) {
         DB::table('partner_status_history')->insert([
             'partner_id' => $id,
             'from_status' => $oldStatus,
             'to_status' => $newStatus,
             'reason' => $reason ? (string) $reason : null,
             'changed_by' => auth()->id(),
             'changed_at' => now(),
             'created_at' => now(),
             'updated_at' => now(),
         ]);
     }

     return redirect()->route('modules.index', 'partners')->with('success', $d['singular'] . ' berhasil diperbarui.');
 }

 public function partnerFollowup(Request $r, int $partner): \Illuminate\Http\RedirectResponse
 {
     $this->definition('partners', 'write');
     abort_unless(DB::table('partners')->where('id', $partner)->exists(), 404);
     $validated = $r->validate([
         'contacted_at' => ['nullable', 'date'], 'contact_method' => ['nullable', 'string', 'max:50'],
         'contact_person' => ['nullable', 'string', 'max:150'], 'note' => ['nullable', 'string', 'max:2000'],
         'result' => ['nullable', 'string', 'max:2000'], 'next_action_at' => ['nullable', 'date'],
         'next_action_note' => ['nullable', 'string', 'max:2000'],
     ]);
     DB::table('partner_followups')->insert([
         'partner_id' => $partner, 'contacted_at' => $validated['contacted_at'] ?? now(),
         'contact_method' => $validated['contact_method'] ?? null, 'officer_id' => auth()->id(),
         'officer_name' => auth()->user()->name, 'contact_person' => $validated['contact_person'] ?? null,
         'note' => $validated['note'] ?? null, 'result' => $validated['result'] ?? null,
         'next_action_at' => $validated['next_action_at'] ?? null, 'next_action_note' => $validated['next_action_note'] ?? null,
         'created_at' => now(), 'updated_at' => now(),
     ]);
     return back()->with('success', 'Tindak lanjut mitra dicatat.');
 }

 /**
  * Buat invoice dari pesanan: salin klien, nomor pesanan, item, subtotal, pajak, total, info tagihan.
  */
 public function createFromOrder(int $order): \Illuminate\Http\RedirectResponse
 {
     $d = $this->definition('invoices', 'write');
     $orderRow = DB::table('orders')->where('id', $order)->first();
     abort_unless($orderRow, 404);

     $items = DB::table('order_items')->where('order_id', $order)->orderBy('id')->get();
     $itemsTotal = round($items->sum('total'), 2);
     $orderDiscount = (float) ($orderRow->order_discount ?? 0);
     $additionalFee = (float) ($orderRow->additional_fee ?? 0);
     $tax = round((float) ($orderRow->tax_amount ?? 0), 2);
     $total = round((float) $orderRow->total_amount, 2);
     // subtotal (sebelum pajak) = total - pajak; jaga konsistensi dengan item.
     $subtotal = round($total - $tax, 2);

     $invoiceNumber = $this->generateNumber('invoices');
     $now = now();

     $invoiceId = DB::transaction(function () use ($orderRow, $items, $invoiceNumber, $subtotal, $tax, $total, $now) {
         $id = DB::table('invoices')->insertGetId([
             'invoice_number' => $invoiceNumber,
             'client_id' => $orderRow->client_id,
             'order_id' => $orderRow->id,
             'issue_date' => $now->toDateString(),
             'due_date' => null,
             'subtotal' => $subtotal,
             'tax_amount' => $tax,
             'total_amount' => $total,
             'amount_paid' => 0,
             'payment_scheme' => $orderRow->payment_scheme ?? 'Tunai',
             'payment_terms' => $orderRow->payment_terms ?? null,
             'dp_amount' => $orderRow->dp_amount ?? 0,
             'status' => 'Draft',
             'created_at' => $now,
             'updated_at' => $now,
         ]);

         foreach ($items as $item) {
             DB::table('invoice_items')->insert([
                 'invoice_id' => $id,
                 'order_item_id' => $item->id,
                 'product_id' => $item->product_id,
                 'item_type' => $item->item_type ?? 'Produk',
                 'product_name' => $item->product_name,
                 'description' => $item->description ?? null,
                 'unit' => $item->unit,
                 'quantity' => $item->quantity,
                 'unit_price' => $item->unit_price,
                 'discount' => $item->discount ?? 0,
                 'total' => $item->total,
                 'created_at' => $now,
                 'updated_at' => $now,
             ]);
         }

         return $id;
     });

     $this->audit('invoices', 'created_from_order', $invoiceId, ['order_id' => $order, 'order_number' => $orderRow->order_number], ['invoice_number' => $invoiceNumber, 'total' => $total]);

     return redirect()->route('modules.index', 'invoices')->with('success', $d['singular'] . ' ' . $invoiceNumber . ' dibuat dari pesanan ' . $orderRow->order_number . '.');
 }

 /**
  * Validasi jumlah pembayaran tidak melebihi sisa tagihan (kecuali diizinkan).
  */
 private function assertPaymentWithinOutstanding(int $invoiceId, float $amount, ?int $excludePaymentId, string $paymentType = 'Cicilan'): void
 {
     // DP harus menjadi transaksi pertama yang terhubung ke invoice.
     if ($paymentType === 'DP') {
         $existing = DB::table('payments')->where('invoice_id', $invoiceId);
         if ($excludePaymentId) {
             $existing->where('id', '<>', $excludePaymentId);
         }
         if ($existing->exists()) {
             throw \Illuminate\Validation\ValidationException::withMessages([
                 'payment_type' => 'DP harus menjadi transaksi pembayaran pertama sebelum cicilan/pelunasan.',
             ]);
         }
     }

     if (config('simlji_payment.allow_overpayment', false)) {
         return;
     }

     $invoice = DB::table('invoices')->where('id', $invoiceId)->first();
     if (! $invoice) {
         return; // existence dicek oleh validasi `exists`
     }

     $total = round((float) $invoice->total_amount, 2);
     $query = DB::table('payments')->where('invoice_id', $invoiceId);
     if ($excludePaymentId) {
         $query->where('id', '<>', $excludePaymentId);
     }
     $paidOthers = round((float) $query->sum('amount'), 2);
     $outstanding = round($total - $paidOthers, 2);

     if ($amount > $outstanding + 0.005) {
         throw \Illuminate\Validation\ValidationException::withMessages([
             'amount' => 'Jumlah pembayaran (Rp ' . number_format($amount, 0, ',', '.') . ') melebihi sisa tagihan (Rp ' . number_format(max($outstanding, 0), 0, ',', '.') . '). Kelebihan bayar tidak diizinkan.',
         ]);
     }
 }

 /**
  * Riwayat: status pesanan, perubahan mitra, tindak lanjut + audit.
  */
 public function history(string $module, int $id): \Illuminate\View\View
 {
     $d = $this->definition($module);
     $table = $d['table'];
     $row = DB::table($table)->where('id', $id)->first();
     abort_unless($row, 404);

     $statusHistory = collect();
     $followups = collect();
     if ($module === 'orders') {
         $statusHistory = DB::table('order_status_history')->where('order_id', $id)->orderByDesc('changed_at')->orderByDesc('id')->get()
             ->map(fn ($h) => (array) $h);
     } elseif ($module === 'partners') {
         $statusHistory = DB::table('partner_status_history')->where('partner_id', $id)->orderByDesc('changed_at')->orderByDesc('id')->get()
             ->map(fn ($h) => (array) $h);
         $followups = DB::table('partner_followups')->where('partner_id', $id)->orderByDesc('contacted_at')->orderByDesc('id')->get()
             ->map(fn ($h) => (array) $h);
     } elseif ($module === 'invoices') {
         $followups = DB::table('collection_followups')->where('invoice_id', $id)->orderByDesc('contacted_at')->orderByDesc('id')->get()
             ->map(fn ($h) => (array) $h);
     }

     $userNames = DB::table('users')->pluck('name', 'id');

     $audit = DB::table('audit_logs')->where('module', $module)->where('record_id', $id)->orderByDesc('created_at')->orderByDesc('id')->get()
         ->map(fn ($a) => (array) $a);

     return view('modules.history', compact('module', 'd', 'row', 'statusHistory', 'followups', 'audit', 'userNames'));
 }

 /**
  * Halaman invoice read-only: detail + item + pembayaran + sisa + riwayat.
  */
 public function showInvoice(int $id): \Illuminate\View\View
 {
     $this->definition('invoices');
     $invoice = DB::table('invoices')->where('id', $id)->first();
     abort_unless($invoice, 404);

     $client = DB::table('clients')->where('id', $invoice->client_id)->first();
     $order = $invoice->order_id ? DB::table('orders')->where('id', $invoice->order_id)->first() : null;
     $items = DB::table('invoice_items')->where('invoice_id', $id)->orderBy('id')->get();
     $payments = DB::table('payments')->where('invoice_id', $id)->orderByDesc('payment_date')->orderByDesc('id')->get();
     $followups = DB::table('collection_followups')->where('invoice_id', $id)->orderByDesc('contacted_at')->get();
     $paid = round((float) $payments->sum('amount'), 2);
     $total = round((float) $invoice->total_amount, 2);
     $outstanding = round(max($total - $paid, 0), 2);
     $userNames = DB::table('users')->pluck('name', 'id');

     return view('modules.invoice', compact('invoice', 'client', 'order', 'items', 'payments', 'followups', 'paid', 'total', 'outstanding', 'userNames'));
 }

 /**
  * Halaman cetak invoice (dokumen resmi untuk dikirim ke klien).
  *
  * Memakai data yang sama dengan showInvoice(), tetapi render bersih tanpa
  * navigasi agar bisa langsung dicetak atau disimpan sebagai PDF dari
  * dialog cetak peramban (Ctrl/Cmd + P -> Simpan sebagai PDF).
  */
 public function printInvoice(int $id): \Illuminate\View\View
 {
     $this->definition('invoices');
     $invoice = DB::table('invoices')->where('id', $id)->first();
     abort_unless($invoice, 404);

     $client = DB::table('clients')->where('id', $invoice->client_id)->first();
     $order = $invoice->order_id ? DB::table('orders')->where('id', $invoice->order_id)->first() : null;
     $items = DB::table('invoice_items')->where('invoice_id', $id)->orderBy('id')->get();
     $payments = DB::table('payments')->where('invoice_id', $id)->orderBy('payment_date')->orderBy('id')->get();
     $paid = round((float) $payments->sum('amount'), 2);
     $total = round((float) $invoice->total_amount, 2);
     $outstanding = round(max($total - $paid, 0), 2);

     // Item dari invoice; bila invoice lama belum punya rincian, ambil dari
     // pesanan asal supaya dokumen tetap bisa dicetak lengkap.
     if ($items->isEmpty() && $order) {
         $items = DB::table('order_items')->where('order_id', $order->id)->orderBy('id')->get();
     }

     $subtotal = round((float) $invoice->subtotal, 2);
     $tax = round((float) ($invoice->tax_amount ?? 0), 2);

     return view('modules.invoice-print', compact(
         'invoice',
         'client',
         'order',
         'items',
         'payments',
         'paid',
         'total',
         'outstanding',
         'subtotal',
         'tax'
     ));
 }

 /**
  * Hitung ulang saldo terbayar invoice + status dari transaksi pembayaran.
  */
 private function recalcInvoice(int $invoiceId): void
 {
     $invoice = DB::table('invoices')->where('id', $invoiceId)->first();
     if (! $invoice) {
         return;
     }

     $paid = round((float) DB::table('payments')->where('invoice_id', $invoiceId)->sum('amount'), 2);
     $total = round((float) $invoice->total_amount, 2);
     $status = (string) $invoice->status;

     $update = ['amount_paid' => $paid, 'updated_at' => now()];

     if ($status !== 'Dibatalkan') {
         if ($total > 0 && $paid >= $total - 0.005) {
             $update['status'] = 'Lunas'; // penuh dibayar
             $update['paid_at'] = DB::table('payments')->where('invoice_id', $invoiceId)->max('payment_date') ?: now()->toDateString();
         } elseif ($paid > 0) {
             $update['status'] = 'Sebagian Dibayar'; // sebagian (DP/cicilan)
             $update['paid_at'] = null;
         } elseif ($status === 'Lunas' || $status === 'Sebagian Dibayar' || $status === 'Terbayar') {
             // kembali tidak ada pembayaran
             $update['status'] = $status === 'Jatuh Tempo' ? 'Jatuh Tempo' : 'Terkirim';
             $update['paid_at'] = null;
         }
         // Jatuh Tempo manual tidak ditimpa bila tidak ada pembayaran.
     }

     DB::table('invoices')->where('id', $invoiceId)->update($update);
 }

 private function workflow(?array $d): ?array
 {
     return $d['workflow'] ?? null;
 }
 private function ensureMaker(?array $d): void
 {
     $workflow = $this->workflow($d);
     abort_if($workflow && ! auth()->user()->hasRole($workflow['maker_roles']), 403, 'Anda tidak berwenang menambah atau mengubah data pada alur ini.');
 }
 private function ensureEditable(?array $d, object $row): void
 {
     $workflow = $this->workflow($d);
     if (! $workflow) {
         return;
     }

     abort_unless(in_array($row->status, $workflow['editable_statuses'], true), 403, 'Data yang sudah diajukan atau disetujui tidak dapat diubah. Gunakan prosedur koreksi.');
 }
 private function applyWorkflowDefaults(?array $d, array $data, ?object $row = null): array
 {
     $workflow = $this->workflow($d);
     if (! $workflow) {
         return $data;
     }

     $data['status'] = $row->status ?? $workflow['draft_status'];
     if (($workflow['set_paid_at'] ?? false) || array_key_exists('paid_at', $data)) {
         $data['paid_at'] = $row->paid_at ?? null;
     }

     return $data;
 }

 /**
  * Kembalikan nama kolom nomor untuk modul tertentu.
  */
 private function numberField(string $module): string
 {
     return match($module) {
         'employees' => 'employee_code',
         'assets'    => 'asset_code',
         'expenses'  => 'expense_number',
         'orders'    => 'order_number',
         'invoices'  => 'invoice_number',
         'contracts' => 'contract_number',
         'money_debts' => 'debt_number',
         'goods_debts' => 'debt_number',
         'utang'     => 'creditor_code',
         'payments'  => 'payment_number',
         default     => '',
     };
 }

 /**
  * Generate nomor urut otomatis untuk modul tertentu.
  * Format: PREFIX-YYYY-NNN  (mis. EXP-2026-009)
  */
 public function generateNumber(string $module): string
 {
     $year = now()->format('Y');
     $map = [
         'employees'      => ['prefix' => 'KRY',  'column' => 'employee_code',   'table' => 'employees'],
         'assets'         => ['prefix' => 'AST',  'column' => 'asset_code',      'table' => 'assets'],
         'expenses'       => ['prefix' => 'EXP',  'column' => 'expense_number',  'table' => 'expenses'],
         'orders'         => ['prefix' => 'ORD',  'column' => 'order_number',    'table' => 'orders'],
         'invoices'       => ['prefix' => 'INV',  'column' => 'invoice_number',  'table' => 'invoices'],
         'contracts'      => ['prefix' => 'KON',  'column' => 'contract_number', 'table' => 'contracts'],
         'money_debts'    => ['prefix' => 'UTU',  'column' => 'debt_number',     'table' => 'money_debts'],
         'goods_debts'    => ['prefix' => 'UTB',  'column' => 'debt_number',     'table' => 'goods_debts'],
         'utang'          => ['prefix' => 'UTG',  'column' => 'creditor_code',   'table' => 'utang'],
         'payments'       => ['prefix' => 'PAY',  'column' => 'payment_number',  'table' => 'payments'],
     ];
     if (! isset($map[$module])) {
         return '';
     }
     $cfg    = $map[$module];
     $prefix = $cfg['prefix'] . '-' . $year . '-';
     $existing = DB::table($cfg['table'])
         ->where($cfg['column'], 'like', $prefix . '%')
         ->pluck($cfg['column']);

     $maxSeq = 0;
     foreach ($existing as $val) {
         $suffix = substr((string) $val, strlen($prefix));
         if (is_numeric($suffix)) {
             $maxSeq = max($maxSeq, (int) $suffix);
         }
     }
     $seq = $maxSeq + 1;

     return $prefix . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
 }

 private function prepareData(string $module, array $data): array
 {
     if (isset($data['attachment']) && $data['attachment'] instanceof \Illuminate\Http\UploadedFile) {
         $file = $data['attachment'];
         $folder = match ($module) {
             'contracts' => 'contracts',
             'legal_documents' => 'legal',
             'invoices' => 'invoices',
             'expenses' => 'expenses',
             'money_debts' => 'debts',
             'goods_debts' => 'debts',
             default => 'documents',
         };
         $path = $file->store($folder, 'local');
         $data['file_path'] = $path;
         $data['file_name'] = $file->getClientOriginalName();
         $data['file_mime'] = $file->getMimeType();
         $data['file_size'] = $file->getSize();
     }
     unset($data['attachment']);

     // Field numerik opsional memakai rule "nullable", sehingga input kosong
     // jadi NULL oleh middleware ConvertEmptyStringsToNull. Kolom DB terkait
     // bertipe NOT NULL dengan DEFAULT 0, jadi NULL yang dikirim eksplisit
     // menimpa default dan memicu error integritas. Samakan dengan 0.
     foreach (['base_salary', 'allowance', 'deduction', 'tax_amount'] as $numericWithDefault) {
         if (array_key_exists($numericWithDefault, $data) && $data[$numericWithDefault] === null) {
             $data[$numericWithDefault] = 0;
         }
     }

     if ($module === 'orders') {
         $data['total_amount'] = round((float) $data['quantity'] * (float) $data['unit_price'], 2);
     }
     if ($module === 'invoices') {
         $data['total_amount'] = round((float) $data['subtotal'] + (float) ($data['tax_amount'] ?? 0), 2);
     }
     if ($module === 'payrolls') {
         $allowance = (float) ($data['allowance'] ?? 0);
         $deduction = (float) ($data['deduction'] ?? 0);
         $basic = (float) $data['basic_salary'];
         $data['gross_salary'] = round($basic + $allowance, 2);
         $data['net_salary'] = round($basic + $allowance - $deduction, 2);
     }
     if ($module === 'activities' && array_key_exists('progress', $data) && array_key_exists('status', $data)) {
         $normalized = $this->normalizeActivityProgress($data['progress'], $data['status']);
         $data['progress'] = $normalized['progress'];
         $data['status'] = $normalized['status'];
     }

     if ($module === 'expenses') {
         $category = ! empty($data['expense_category_id'])
             ? DB::table('expense_categories')->where('id', $data['expense_category_id'])->value('name')
             : null;
         $data['category'] = $category ?: ($data['category'] ?? 'Lainnya');
     }
     if ($module === 'assets') {
         $category = ! empty($data['asset_category_id'])
             ? DB::table('asset_categories')->where('id', $data['asset_category_id'])->value('name')
             : null;
         $data['category'] = $category ?: ($data['category'] ?? 'Lainnya');
     }
     if ($module === 'goods_debts' && array_key_exists('quantity', $data)) {
         $data['total_value'] = round((float) $data['quantity'] * (float) ($data['unit_price'] ?? 0), 2);
     }

     return $data;
 }
  /**
   * Slip gaji lama (route payrolls.slip) dialihkan ke implementasi Tim 1
   * supaya hanya ada satu logika hak akses dan satu tampilan slip.
   * Nama route dan URL dipertahankan agar tautan lama tetap bekerja.
   */
  public function payslip(int $id)
  {
      return app(\App\Http\Controllers\Tim1\PayrollController::class)
          ->slip(\App\Models\Payroll::findOrFail($id));
  }

  /**
   * Generate massal lama (route payrolls.generate-batch) dialihkan ke
   * PayrollService Tim 1 agar aturan bisnis hanya hidup di satu tempat.
   */
  public function generateBatchPayroll(Request $r)
  {
      $d = $this->definition('payrolls');
      $this->ensureMaker($d);

      $validated = $r->validate([
          'period' => ['required', 'date_format:Y-m'],
      ]);

      $count = app(\App\Services\Tim1\PayrollService::class)
          ->generateBatch($validated['period'], $r->user(), $r->ip());

      return redirect()->route('tim1.payroll.index', ['periode' => $validated['period']])
          ->with(
              $count > 0 ? 'success' : 'info',
              $count > 0
                  ? "Berhasil membuat {$count} draft payroll untuk periode {$validated['period']}."
                  : "Semua karyawan aktif sudah memiliki payroll untuk periode {$validated['period']}."
          );
  }

  public function download(string $module,int $id)
 {
     $d=$this->definition($module);$this->ensureAction($module,'download');
     abort_unless(in_array($module,['contracts','legal_documents','invoices','expenses','money_debts','goods_debts']),404);
     $row=$this->scopedQuery($module,$d)->where('id',$id)->first();
     abort_unless($row && $row->file_path && Storage::disk('local')->exists($row->file_path),404);

     // URL lama tetap bekerja sebagai alias ke satu penyimpanan lampiran.
     // File lama sudah disalin ke tabel attachments oleh migrasi 2026_12_06_000001.
     if (in_array($module,['contracts','invoices'],true)) {
         $attachment=DB::table('attachments')->where('attachable_type',$module)->where('attachable_id',$id)->where('path',$row->file_path)->first();
         if ($attachment) {
             return redirect()->route('attachments.download',$attachment->id);
         }
     }

     return Storage::disk('local')->download($row->file_path,$row->file_name ?: basename($row->file_path));
 }
 private function audit(string $module,string $action,int $id,?array $before,?array $after):void{DB::table('audit_logs')->insert(['user_id'=>auth()->id(),'module'=>$module,'action'=>$action,'record_id'=>$id,'before_data'=>$before?json_encode($before):null,'after_data'=>$after?json_encode($after):null,'ip_address'=>request()->ip(),'created_at'=>now(),'updated_at'=>now()]);}
}
