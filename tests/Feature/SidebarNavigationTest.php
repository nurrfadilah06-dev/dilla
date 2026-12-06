<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SidebarNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_sidebar_has_only_nonempty_sections_for_each_role(): void
    {
        $roles = ['super_admin', 'director', 'hr', 'finance', 'operations', 'staff'];
        $sections = [
            'MENU UTAMA' => [],
            'SUMBER DAYA MANUSIA' => ['employees', 'attendances', 'payrolls', 'tim1_schedules', 'tim1_payroll'],
            'OPERASIONAL & BISNIS' => ['activities', 'assets', 'partners', 'clients', 'products', 'orders', 'tim1_visits', 'tim1_schedule_approvals'],
            'DOKUMEN & KEUANGAN' => ['contracts', 'legal_documents', 'invoices', 'payments', 'piutang', 'utang', 'expenses', 'expense_categories', 'money_debts', 'goods_debts'],
        ];

        foreach ($roles as $role) {
            $employeeId = $role === 'staff'
                ? \Illuminate\Support\Facades\DB::table('employees')->insertGetId([
                    'employee_code' => 'SIDEBAR-STAFF',
                    'name' => 'Sidebar Staff',
                    'created_at' => now(),
                    'updated_at' => now(),
                ])
                : null;

            $user = User::create([
                'name' => ucfirst($role),
                'email' => $role.'@sidebar.example.test',
                'password' => 'LongPassphrase!2026',
                'role' => $role,
                'employee_id' => $employeeId,
                'is_active' => true,
            ]);

            $content = $this->actingAs($user)->get('/')->assertOk()->getContent();
            preg_match_all('/<div class="nav-caption">([^<]+)<\/div>/', $content, $matches);

            $expectedCaptions = ['MENU UTAMA'];
            foreach (array_slice($sections, 1, null, true) as $caption => $keys) {
                foreach ($keys as $key) {
                    if (\App\Support\MenuAccess::allowsMenu($user, $key)) {
                        $expectedCaptions[] = $caption;
                        break;
                    }
                }
            }

            // PRD Modul Perancang Sistem: menu Rancangan Sistem kini
            // diberikan ke semua peran, sehingga seksi PENGELOLAAN SISTEM
            // selalu tampil (paling tidak berisi menu itu).
            $expectedCaptions[] = 'PENGELOLAAN SISTEM';
            if (in_array($role, ['super_admin', 'director', 'finance'], true)) {
                $expectedCaptions[] = 'ANALISIS & LAPORAN';
            }

            $expectedCaptions[] = 'AKUN';

            $this->assertSame($expectedCaptions, $matches[1], "Unexpected sidebar sections for role {$role}.");
            $this->assertStringContainsString('Ubah Kata Sandi', $content);
            $this->assertDoesNotMatchRegularExpression(
                '/<div class="nav-section">\s*<div class="nav-caption">[^<]*<\/div>\s*<\/div>/',
                $content,
                "Empty sidebar section rendered for role {$role}."
            );
        }
    }
}
