<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Periode penggajian dipilih lewat kalender bulan, bukan diketik manual.
 */
class PayrollPeriodPickerTest extends TestCase
{
    use RefreshDatabase;

    private function hr(): User
    {
        return User::create([
            'name' => 'HR', 'email' => 'hr-period@example.test',
            'password' => 'LongPassphrase!2026', 'role' => 'hr', 'is_active' => true,
        ]);
    }

    public function test_create_page_uses_month_picker_for_period(): void
    {
        Carbon::setTestNow('2026-12-01 09:00:00');

        $response = $this->actingAs($this->hr())->get('/penggajian/buat');

        $response->assertOk()
            ->assertSee('month-picker', false)
            ->assertSee('Pilih periode penggajian')
            ->assertSee('name="payroll_period"', false)
            ->assertSee('value="2026-12"', false)
            ->assertDontSee('type="month"', false);

        Carbon::setTestNow();
    }

    public function test_filter_shows_all_periods_option_when_empty(): void
    {
        $response = $this->actingAs($this->hr())->get('/penggajian');

        $response->assertOk()
            ->assertSee('Semua periode')
            ->assertSee('name="periode"', false);
    }

    public function test_selected_period_is_preserved_in_filter(): void
    {
        $response = $this->actingAs($this->hr())->get('/penggajian?periode=2026-11');

        // Label bulan dirender Alpine di browser; server hanya menyimpan nilainya.
        $response->assertOk()
            ->assertSee('value="2026-11"', false)
            ->assertSee('x-text="label"', false)
            ->assertDontSee('Semua periode</span>', false);
    }
}