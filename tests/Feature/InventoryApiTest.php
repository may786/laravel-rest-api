<?php
namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryApiTest extends TestCase {
    use RefreshDatabase;
    private const BASE = '/api/v1/products';

    protected function setUp(): void {
        parent::setUp();
        config(['demo.token' => 'test-only-secret']);
    }
    private function data(string $sku='ST-100'): array {
        return ['sku'=>$sku,'name'=>'Demo desk','category'=>'Furniture','price_cents'=>25000];
    }
    private function product(): int {
        return $this->withToken('test-only-secret')->postJson(self::BASE,$this->data())
            ->assertCreated()->assertJsonPath('data.stock',0)->json('data.id');
    }
    public function test_token_required(): void {
        $this->getJson(self::BASE)->assertUnauthorized();
    }
    public function test_create_list_and_duplicate_sku(): void {
        $id = $this->product();
        $this->postJson(self::BASE,$this->data('st-100'))->assertConflict();
        $this->getJson(self::BASE.'?q=ST&per_page=1')->assertOk()->assertJsonPath('total',1);
        $this->getJson(self::BASE.'/'.$id)->assertOk()->assertJsonPath('data.price_cents',25000);
    }
    public function test_metadata_optimistic_concurrency(): void {
        $id = $this->product();
        $this->patchJson(self::BASE.'/'.$id,['expected_version'=>1,'name'=>'Updated'])
            ->assertOk()->assertJsonPath('data.version',2);
        $this->patchJson(self::BASE.'/'.$id,['expected_version'=>1,'price_cents'=>1])->assertConflict();
        $this->getJson(self::BASE.'/'.$id)->assertOk()->assertJsonPath('data.price_cents',25000);
    }
    public function test_stock_movements_and_no_negative_stock(): void {
        $id = $this->product(); $url = self::BASE.'/'.$id.'/stock-movements';
        $this->postJson($url,['delta'=>5,'reason'=>'Received','expected_version'=>1])
            ->assertCreated()->assertJsonPath('product.stock',5)->assertJsonPath('product.version',2);
        $this->postJson($url,['delta'=>-6,'reason'=>'Issue','expected_version'=>2])->assertConflict();
        $this->postJson($url,['delta'=>-2,'reason'=>'Issue','expected_version'=>2])
            ->assertCreated()->assertJsonPath('product.stock',3);
        $this->postJson($url,['delta'=>-2,'reason'=>'Retry','expected_version'=>2])->assertConflict();
        $this->getJson($url)->assertOk()->assertJsonPath('total',2)->assertJsonPath('data.0.stock_after',3);
    }
    public function test_archive_enforces_zero_stock_and_retains_history(): void {
        $id = $this->product(); $url = self::BASE.'/'.$id;
        $this->postJson($url.'/stock-movements',['delta'=>1,'reason'=>'Received','expected_version'=>1])->assertCreated();
        $this->deleteJson($url.'?expected_version=2')->assertConflict();
        $this->postJson($url.'/stock-movements',['delta'=>-1,'reason'=>'Issued','expected_version'=>2])->assertCreated();
        $this->deleteJson($url.'?expected_version=3')->assertNoContent();
        $this->getJson(self::BASE)->assertOk()->assertJsonPath('total',0);
        $this->getJson(self::BASE.'?active=0')->assertOk()->assertJsonPath('total',1);
        $this->getJson($url.'/stock-movements')->assertOk()->assertJsonPath('total',2);
        $this->patchJson($url,['expected_version'=>4,'name'=>'Fail'])->assertConflict();
    }
    public function test_invalid_payloads_and_missing_resource(): void {
        $this->withToken('test-only-secret')->postJson(self::BASE,array_replace($this->data(),['price_cents'=>-1]))->assertUnprocessable();
        $id = $this->product();
        $this->patchJson(self::BASE.'/'.$id,['expected_version'=>1,'stock'=>200])->assertUnprocessable();
        $this->postJson(self::BASE.'/'.$id.'/stock-movements',['delta'=>0,'reason'=>'No-op','expected_version'=>1])->assertUnprocessable();
        $this->getJson(self::BASE.'/99999')->assertNotFound();
    }
}
