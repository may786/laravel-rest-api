<?php
namespace Tests\Feature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
class TaskTest extends TestCase {
    use RefreshDatabase;
    protected function setUp():void{parent::setUp();config(['demo.token'=>'test-only-secret']);}
    public function test_authentication_required():void{$this->getJson('/api/tasks')->assertUnauthorized();}
    public function test_crud():void{
        $this->withToken('test-only-secret');
        $id=$this->postJson('/api/tasks',['title'=>'Ship feature'])->assertCreated()->json('id');
        $this->getJson('/api/tasks/'.$id)->assertOk()->assertJsonPath('status','todo');
        $this->patchJson('/api/tasks/'.$id,['status'=>'done'])->assertOk()->assertJsonPath('status','done');
        $this->getJson('/api/tasks?status=done')->assertOk()->assertJsonPath('total',1);
        $this->deleteJson('/api/tasks/'.$id)->assertNoContent();
        $this->getJson('/api/tasks/'.$id)->assertNotFound();
    }
    public function test_validation():void{$this->withToken('test-only-secret')->postJson('/api/tasks',['title'=>'','status'=>'invalid'])->assertUnprocessable(); }
}
