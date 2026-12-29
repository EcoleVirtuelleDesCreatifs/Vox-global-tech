<?php

namespace Tests\Feature;

use App\Mail\VoxMail;
use App\Models\Order;
use App\Models\Publication;
use App\Models\Setting;
use App\Services\XPaye;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class XPayeTest extends TestCase
{
    private Publication $p;
    private array $pay;
    private array $buyer = ['first_name' => 'Awa', 'last_name' => 'Koné', 'email' => 'awa@exemple.ci', 'country' => 'CI', 'phone' => '07 00 00 00 01'];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        Storage::disk('local')->put('publications/x.pdf', '%PDF');
        $this->mode('xp_live_sk_1');
        $this->p = Publication::create(['slug' => 'livre', 'title' => 'Livre', 'type' => 'Livre', 'price' => 25000, 'color' => 'ink', 'format' => 'PDF', 'file_path' => 'publications/x.pdf', 'published_on' => today()]);
        $this->pay = ['id' => 'pay_1', 'object' => 'payment', 'livemode' => true, 'status' => 'pending', 'amount' => 25000, 'currency' => 'XOF'];
        Http::fake(['*/checkout/sessions' => fn () => Http::response(['object' => 'checkout_session', 'payment' => $this->pay, 'checkout_url' => 'https://pay-v2.xpaye.africa/c/pay_1']),
            '*/payments/pay_1' => fn () => Http::response($this->pay)]);
    }

    private function mode(string $key): void
    {
        $this->setSetting(['xpaye_on' => true, 'xpaye_key' => Crypt::encryptString($key), 'xpaye_secret' => Crypt::encryptString('whsec_x')]);
    }

    private function buy(array $x = []): Order
    {
        $r = $this->post('/publication/livre/acheter', $x + $this->buyer)->assertSessionHasNoErrors();
        $o = Order::latest('id')->first();
        $r->assertRedirect(route('payment', $o));

        return $o;
    }

    private function notify(array $object, ?int $t = null, string $secret = 'whsec_x')
    {
        $raw = json_encode(['id' => 'evt_1', 'object' => 'event', 'type' => 'payment.succeeded', 'data' => ['object' => $object]]);
        $t ??= time();

        return $this->call('POST', '/webhooks/xpaye', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_XPAYE_SIGNATURE' => "t=$t,v1=".hash_hmac('sha256', $t.'.'.$raw, $secret)], $raw);
    }

    public function test_reader_pays_and_downloads_the_file(): void
    {
        $this->get('/publication/livre')->assertOk()->assertSee('traité par XPaye')->assertSee('Payer 25');
        $o = $this->buy();
        Http::assertSent(fn ($r) => $r->url() === 'https://api-v2.xpaye.africa/v1/checkout/sessions' && $r['amount'] === 25000 && $r['currency'] === 'XOF' && $r['customer']['phone'] === '+2250700000001'
            && $r['merchant_reference'] === 'VTG-'.$o->id && $r->hasHeader('Idempotency-Key') && $r->hasHeader('Authorization', 'Bearer xp_live_sk_1'));
        $this->get(route('payment', $o))->assertOk()->assertSee('location.assign("https:\/\/pay-v2.xpaye.africa\/c\/pay_1")', false);
        $this->get(route('payment', $o))->assertDontSee('location.assign', false); // le bouton « retour » ne renvoie pas en boucle
        $this->get(route('payment.file', $o))->assertNotFound();

        // Une fausse annonce ne suffit pas : l'état est relu chez XPaye
        $this->notify(['status' => 'succeeded'] + $this->pay)->assertOk();
        $this->assertSame('en attente', $o->fresh()->status);
        $this->pay['status'] = 'succeeded';
        $this->notify($this->pay, secret: 'whsec_faux')->assertStatus(401);
        $this->notify($this->pay, time() - 400)->assertStatus(401);
        $this->notify($this->pay)->assertOk();
        $this->notify($this->pay)->assertOk();
        $this->assertSame('payée', $o->fresh()->status);
        Mail::assertSentCount(2);
        Mail::assertSent(VoxMail::class, fn ($m) => $m->hasTo('awa@exemple.ci') && str_contains($m->button['label'], 'Télécharger'));
        $this->get(route('payment', $o))->assertSee('Télécharger mon fichier');
        $this->get(route('payment.file', $o))->assertOk()->assertDownload('livre.pdf');
        Order::whereKey($o->id)->update(['downloads' => 10]);
        $this->get(route('payment.file', $o))->assertRedirect()->assertSessionHas('pay_err');

        Order::whereKey($o->id)->update(['downloads' => 0]);
        $this->pay['status'] = 'refunded';
        $this->notify(['id' => 'rf_1', 'object' => 'refund', 'payment' => 'pay_1'])->assertOk();
        $this->assertSame('remboursée', $o->fresh()->status);
        $this->get(route('payment.file', $o))->assertNotFound();
    }

    public function test_wrong_amount_or_mode_is_never_accepted(): void
    {
        $o = $this->buy();
        foreach ([['amount' => 100], ['currency' => 'GNF'], ['livemode' => false], ['id' => 'pay_autre']] as $bad) {
            Cache::flush();
            $good = $this->pay;
            $this->pay = $bad + ['status' => 'succeeded'] + $good;
            $this->getJson(route('payment.state', $o))->assertExactJson(['status' => 'en attente']);
            $this->pay = $good;
        }
        Cache::flush();
        $this->pay['status'] = 'succeeded';
        $this->get(route('payment.back', $o).'?payment=pay_1')->assertOk();
        $this->assertTrue($o->fresh()->paid());
    }

    public function test_test_mode_is_only_for_the_team(): void
    {
        $this->mode('xp_test_sk_1');
        $this->get('/publication/livre')->assertSee('Envoyer ma commande')->assertDontSee('traité par XPaye');
        $this->post('/publication/livre/acheter', $this->buyer)->assertNotFound();
        $this->actingAs($this->admin());
        $this->get('/publication/livre')->assertSee('Mode test');
        $o = $this->buy();
        Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://api-sandbox-v2.xpaye.africa/v1/'));
        $this->pay = ['status' => 'succeeded', 'livemode' => false] + $this->pay;
        $this->notify($this->pay)->assertOk();
        $this->assertTrue($o->fresh()->paid());
        $this->get('/admin/ventes')->assertOk()->assertSee('<strong>0 F</strong>', false); // hors chiffre d'affaires
    }

    public function test_printed_book_needs_an_address_and_is_tracked(): void
    {
        $this->p->update(['delivery' => 'choix']);
        $this->post('/publication/livre/acheter', ['format' => 'imprime'] + $this->buyer)->assertSessionHasErrors('address', null, 'order');
        $o = $this->buy(['format' => 'imprime', 'address' => 'Cocody, Abidjan']);
        $this->pay['status'] = 'succeeded';
        $this->notify($this->pay)->assertOk();
        Mail::assertSent(VoxMail::class, fn ($m) => $m->heading === 'Livre imprimé à envoyer');
        $this->get(route('payment', $o))->assertSee('pour la livraison')->assertDontSee('Télécharger');
        $this->get(route('payment.file', $o))->assertNotFound();
        $this->actingAs($this->admin())->get('/admin/ventes')->assertSee('Cocody, Abidjan')->assertSee('Marquer envoyée');
        $this->post(route('admin.sales.sent', $o))->assertSessionHas('ok');
        $this->assertNotNull($o->fresh()->sent_at);
    }

    public function test_nothing_is_sold_without_a_file(): void
    {
        $this->p->update(['file_path' => null]);
        $this->get('/publication/livre')->assertSee('Envoyer ma commande');
        $this->actingAs($this->admin())->get('/admin/ventes')->assertSee('Fichier manquant');
        $this->p->update(['delivery' => 'imprime']);
        $this->get('/publication/livre')->assertSee('Adresse de livraison');
    }

    public function test_foreign_payment_page_is_refused(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['*' => Http::response(['payment' => $this->pay, 'checkout_url' => 'https://xpaye.africa.pirate.test/c'])]);
        $this->post('/publication/livre/acheter', $this->buyer)->assertSessionHas('pay_err');
        $this->assertSame(0, Order::count());
    }

    public function test_xpaye_outage_makes_the_notification_come_back(): void
    {
        $o = $this->buy();
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['*' => Http::response('', 500)]);
        $this->notify($this->pay)->assertStatus(503);
        $this->assertSame('en attente', $o->fresh()->status);
    }

    public function test_admin_connects_the_counter(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['*/payments?*' => Http::sequence()->push(['error' => ['code' => 'api_key_invalid']], 401)->push(['data' => []]), '*/webhook-endpoints' => Http::response(['id' => 'we_1', 'secret' => 'whsec_neuf'])]);
        $this->actingAs($this->admin());
        $this->put('/admin/ventes/xpaye', ['xpaye_key' => 'xp_live_pk_1'])->assertSessionHasErrors('xpaye_key');
        $this->put('/admin/ventes/xpaye', ['xpaye_key' => 'xp_live_sk_2', 'xpaye_on' => 1])->assertSessionHas('err');
        $this->assertFalse(XPaye::ready());
        $this->assertNull(XPaye::webhookSecret());
        $this->put('/admin/ventes/xpaye', ['xpaye_on' => 1])->assertSessionHas('ok');
        $this->assertTrue(XPaye::ready());
        $this->post('/admin/ventes/xpaye/notifications')->assertSessionHas('ok');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/webhook-endpoints') && str_ends_with($r['url'], '/webhooks/xpaye'));
        $this->assertSame('whsec_neuf', XPaye::webhookSecret());
        $this->assertStringNotContainsString('whsec_neuf', json_encode(Setting::pluck('value', 'key')));
        $this->get('/admin/ventes')->assertOk()->assertDontSee('xp_live_sk_2');
    }

    public function test_phone_numbers_are_international(): void
    {
        foreach ([['0700000001', 'CI', '+2250700000001'], ['771234567', 'SN', '+221771234567'], ['0612345678', 'FR', '+33612345678'], ['0161234567', 'BJ', '+2290161234567']] as [$n, $c, $out]) $this->assertSame($out, XPaye::phone($n, $c));
    }
}
