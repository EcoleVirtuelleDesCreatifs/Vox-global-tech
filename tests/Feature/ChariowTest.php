<?php

namespace Tests\Feature;

use App\Mail\VoxMail;
use App\Models\Lead;
use App\Models\Order;
use App\Models\Publication;
use App\Services\Chariow;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ChariowTest extends TestCase
{
    private Publication $p;
    private array $buyer = ['first_name' => 'Awa', 'last_name' => 'Koné', 'email' => 'awa@exemple.ci', 'country' => 'CI', 'phone' => '+225 07 00 00 00 00'];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['app.url' => 'https://voxtechglobal.com']);
        $this->setSetting(['chariow_on' => true, 'chariow_key' => Crypt::encryptString('sk_test'), 'chariow_secret' => Crypt::encryptString('whsec_x')]);
        $this->p = Publication::create(['slug' => 'livre', 'title' => 'Livre', 'type' => 'Livre', 'price' => 25000, 'color' => 'ink', 'chariow_product' => 'prd_1', 'published_on' => today()]);
    }

    private function sale(string $status = 'awaiting_payment', int $v = 25000): array
    {
        return ['id' => 'sal_1', 'status' => $status, 'amount' => ['value' => $v, 'currency' => 'XOF']];
    }

    private function open(array $extra = []): Order
    {
        Http::fake($extra + ['api.chariow.com/v1/checkout' => Http::response(['data' => ['step' => 'payment', 'purchase' => $this->sale(), 'payment' => ['checkout_url' => 'https://pay.test/x']]])]);
        $r = $this->post('/publication/livre/acheter', $this->buyer);
        $o = Order::sole();
        $r->assertRedirect(route('payment', $o));

        return $o;
    }

    private function pulse(array $body, ?string $secret = 'whsec_x', string $id = 'd1')
    {
        $raw = json_encode($body);

        return $this->call('POST', '/webhooks/chariow', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CHARIOW_SIGNATURE' => 'sha256='.hash_hmac('sha256', $raw, (string) $secret), 'HTTP_X_PULSE_DELIVERY_ID' => $id], $raw);
    }

    public function test_reader_pays_inside_the_site(): void
    {
        $this->get('/publication/livre')->assertOk()->assertSee('Payer 25')->assertSee('Acheter le livre')->assertDontSee('Envoyer ma commande');
        $o = $this->open();
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/checkout') && $r->hasHeader('Authorization', 'Bearer sk_test') && $r['phone'] === ['number' => '0700000000', 'country_code' => 'CI']
            && $r['embed_origins'] === ['https://voxtechglobal.com'] && $r['custom_metadata']['commande'] === $o->token && ! isset($r['customer_ip']));
        $page = $this->get(route('payment', $o))->assertOk()->assertSee('src="https://pay.test/x"', false)->assertSee('noindex');
        $this->assertStringContainsString("frame-src 'self' https:", $page->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("frame-src 'self';", $this->get('/publication/livre')->headers->get('Content-Security-Policy'));

        $this->pulse(['event' => 'successful.sale', 'sale' => $this->sale('completed')], 'faux')->assertStatus(401);
        $this->assertSame('en attente', $o->fresh()->status);
        $this->pulse(['event' => 'successful.sale', 'sale' => $this->sale('completed')])->assertOk();
        $this->pulse(['event' => 'successful.sale', 'sale' => $this->sale('completed')], id: 'd2')->assertOk();
        $this->pulse(['event' => 'failed.sale', 'sale' => $this->sale('failed')], id: 'd3')->assertOk();
        $this->assertSame('payée', $o->fresh()->status);
        Mail::assertSentCount(1);
        Mail::assertSent(VoxMail::class, fn ($m) => str_contains($m->mailSubject, 'Vente : Livre'));
        $this->get(route('payment', $o))->assertSee('votre achat est confirmé')->assertDontSee('<iframe', false);
        $this->actingAs($this->admin())->get('/admin/ventes')->assertOk()->assertSee('awa@exemple.ci')->assertDontSee('sk_test');
    }

    public function test_coming_back_never_confirms_a_sale_by_itself(): void
    {
        $status = 'awaiting_payment';
        $o = $this->open(['api.chariow.com/v1/sales/*' => function () use (&$status) { return Http::response(['data' => $this->sale($status)]); }]);
        $this->get(route('payment.back', $o))->assertOk()->assertSee('window.top.location', false);
        $this->assertSame('en attente', $o->fresh()->status);
        $status = 'completed';
        Cache::flush();
        $this->getJson(route('payment.state', $o))->assertExactJson(['status' => 'payée']);

        $late = Order::create(['token' => 'z', 'title' => 'T', 'sale_id' => 'sal_2', 'email' => 'a@b.ci', 'phone' => '1', 'country' => 'CI', 'first_name' => 'A', 'last_name' => 'B']);
        Order::whereKey($late->id)->update(['created_at' => now()->subDays(5)]);
        $this->artisan('vox:ventes')->assertSuccessful();
        $this->assertSame('abandonnée', $late->fresh()->status);
    }

    public function test_problems_are_explained_and_leave_no_order(): void
    {
        $this->post('/publication/livre/acheter', ['phone' => 'abc'] + $this->buyer)->assertSessionHasErrors('phone', null, 'order');
        $go = function (array $reply, int $code = 200) {
            Http::swap(new \Illuminate\Http\Client\Factory);
            Http::fake(['*' => Http::response($reply, $code)]);

            return $this->post('/publication/livre/acheter', $this->buyer)->assertRedirect($this->p->url().'#obtenir');
        };
        $go(['message' => 'Invalid phone'], 400)->assertSessionHas('pay_err');
        $go(['message' => 'x'], 401)->assertSessionHas('pay_err');
        $go(['data' => ['step' => 'already_purchased', 'purchase' => null]])->assertSessionHas('pub_ok');
        $go(['data' => ['step' => 'payment', 'purchase' => $this->sale(v: 30000), 'payment' => ['checkout_url' => 'https://pay.test/x']]])->assertSessionHas('pay_err');
        $this->assertSame(0, Order::count());
    }

    public function test_admin_connects_links_and_closes_the_counter(): void
    {
        $this->actingAs($this->admin());
        Http::fake(['*/products/prd_1' => Http::response(['data' => ['status' => 'published', 'type' => 'downloadable', 'pricing' => ['current_price' => ['value' => 20000, 'currency' => 'XOF']]]]),
            '*/products*' => Http::response(['data' => []]), '*/sales*' => Http::sequence()->push(['message' => 'scope'], 403)->push(['data' => []])]);
        $d = ['_pub' => $this->p->id, 'title' => 'Livre', 'type' => 'Livre', 'color' => 'ink', 'chariow_product' => 'prd_1'];
        $this->put('/admin/bibliotheque/'.$this->p->id, $d + ['price' => 25000])->assertSessionHasErrors('chariow_product');
        $this->put('/admin/bibliotheque/'.$this->p->id, $d + ['price' => 20000])->assertSessionHasNoErrors();
        $this->put('/admin/ventes/reglages', ['chariow_on' => 1, 'chariow_key' => 'nouvelle'])->assertSessionHas('err');
        $this->assertFalse(Chariow::ready());
        $this->put('/admin/ventes/reglages', ['chariow_on' => 1])->assertSessionHas('ok');
        $this->assertTrue(Chariow::ready());
        $this->assertSame('nouvelle', Chariow::key());
        $this->assertStringNotContainsString('nouvelle', json_encode(\App\Models\Setting::pluck('value', 'key')));
        $this->delete('/admin/ventes/reglages')->assertSessionHas('ok');
        // Guichet fermé : retour au formulaire de commande
        $this->get('/publication/livre')->assertSee('Envoyer ma commande');
        $this->post('/publication/livre/acheter', $this->buyer)->assertNotFound();
        $this->post('/publication/livre/obtenir', ['name' => 'A', 'email' => 'a@b.ci'])->assertSessionHas('pub_ok');
        $this->assertSame(1, Lead::where('kind', 'Commande')->count());
        $this->actingAs($this->userWithRole('Contributeur'))->get('/admin/ventes')->assertDontSee('Total encaissé');
    }

    public function test_phone_numbers_are_sent_in_national_form(): void
    {
        foreach ([['+225 0701020304', 'CI', '0701020304'], ['00221 77 123 45 67', 'SN', '771234567'], ['07-01-02-03-04', 'CI', '0701020304'], ['+33612345678', 'CI', '33612345678']] as [$in, $c, $out]) $this->assertSame($out, Chariow::phone($in, $c));
    }
}
