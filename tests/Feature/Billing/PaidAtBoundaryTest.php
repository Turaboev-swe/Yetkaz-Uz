<?php

namespace Tests\Feature\Billing;

use App\Enums\BillingPlan;
use App\Filament\Admin\Resources\InvoiceResource\Pages\ListInvoices;
use App\Models\District;
use App\Models\Restaurant;
use App\Models\RestaurantInvoice;
use App\Models\Staff;
use App\Services\Billing\InvoiceService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Billing\Concerns\RecordsTariffs;
use Tests\TestCase;

/**
 * Regressiya: "To'landi" / "To'lov qo'shish" modalini ochib, HECH NARSAGA TEGMAY yuborganda bugungi sana
 * `before_or_equal` xatosini bermasligi kerak.
 *
 * Sabab edi: Filament DatePicker boshlang'ich '2026-12-01' ni `createFromFormat('Y-m-d')` bilan hydrate qilganda
 * hozirgi vaqtni (UTC) qo'shib qo'yadi ('2026-12-01 10:23:00'), `maxDate` esa faqat sana edi (yarim tun).
 * `callTableAction(..., ['paid_at' => ...])` hydrate'ni aylanib o'tadi — shuning uchun modal ochiladi (mount).
 */
class PaidAtBoundaryTest extends TestCase
{
    use RecordsTariffs;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function invoice(): RestaurantInvoice
    {
        $admin = Staff::factory()->platformAdmin()->create();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::actingAs($admin, 'admin');

        $restaurant = $this->recordTariff(Restaurant::factory()->for(District::factory())->create([
            'billing_plan' => BillingPlan::Fixed,
            'monthly_fee' => 10_000_000,
            'is_test' => false,
        ]));

        return app(InvoiceService::class)->generate($restaurant, '2026-11');
    }

    /** @return array<string, array{0: string, 1: string}> action nomi × Toshkent vaqti → kutilgan "bugun" (Toshkent) */
    public static function submissions(): array
    {
        $cases = [];
        foreach (['markPaid', 'addPayment'] as $action) {
            $cases["$action @ 2026-12-01 15:23 Tashkent"] = [$action, '2026-12-01 15:23', '2026-12-01'];
            // UTC bo'yicha hali 1-dekabr (21:00), Toshkentda esa 2-dekabr
            $cases["$action @ 2026-12-02 02:00 Tashkent (UTC: 1-dekabr)"] = [$action, '2026-12-02 02:00', '2026-12-02'];
        }

        return $cases;
    }

    #[DataProvider('submissions')]
    public function test_untouched_modal_with_default_today_is_accepted_and_saved_as_plain_date(string $action, string $tashkentNow, string $today): void
    {
        $invoice = $this->invoice();
        $this->travelTo(Carbon::parse($tashkentNow, 'Asia/Tashkent'));

        Livewire::test(ListInvoices::class)
            ->mountTableAction($action, $invoice)
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $payment = $invoice->payments()->first();
        $this->assertNotNull($payment, 'to\'lov yozilishi kerak');
        // Ustun turi: date (vaqtsiz) — xom qiymat faqat sana.
        $this->assertSame($today, DB::table('restaurant_payments')->where('id', $payment->id)->value('paid_at'));
    }

    #[DataProvider('submissions')]
    public function test_tomorrow_in_tashkent_is_rejected_with_before_or_equal(string $action, string $tashkentNow, string $today): void
    {
        $invoice = $this->invoice();
        $this->travelTo(Carbon::parse($tashkentNow, 'Asia/Tashkent'));

        $component = Livewire::test(ListInvoices::class)->mountTableAction($action, $invoice);

        // Brauzer tanlanganda "YYYY-MM-DD HH:mm:ss" yuboradi (soat — holatdagi soat); ertangi kun.
        $mounted = (string) $component->get('mountedTableActionsData.0.paid_at');
        $tomorrow = Carbon::parse($mounted)->addDay()->format('Y-m-d H:i:s');
        $this->assertStringStartsWith(Carbon::parse($today)->addDay()->toDateString(), $tomorrow);

        $component
            ->set('mountedTableActionsData.0.paid_at', $tomorrow)
            ->callMountedTableAction()
            ->assertHasTableActionErrors(['paid_at' => ['before_or_equal']]);

        $this->assertSame(0, $invoice->payments()->count());
    }
}
