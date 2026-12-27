<?php

namespace Tests\Feature;

use App\Domain\ManagementSecretariat\SecretariatTraining;
use App\Enums\SecretariatRole;
use App\Models\Company;
use App\Models\SecretariatMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManagementSecretariatTrainingTest extends TestCase
{
    use RefreshDatabase;
    public function test_all_26_delivered_videos_and_captions_match_integrity_manifest(): void
    {
        $manifest=json_decode(file_get_contents(resource_path('secretariat-training/manifest.json')),true,512,JSON_THROW_ON_ERROR);
        $lessons=$manifest['lessons'];
        $this->assertCount(26,$lessons);
        $this->assertSame(array_map(fn($i)=>str_pad((string)$i,2,'0',STR_PAD_LEFT),range(1,26)),array_column($lessons,'id'));
        foreach($lessons as $lesson) {
            $id=$lesson['id'];
            $this->assertTrue(SecretariatTraining::ready($id),'Missing lesson '.$id);
            $this->assertSame($lesson['mp4_sha256'],hash_file('sha256',SecretariatTraining::file($id,'mp4')));
            $this->assertSame($lesson['vtt_sha256'],hash_file('sha256',SecretariatTraining::file($id,'vtt')));
            $this->assertStringStartsWith('WEBVTT',file_get_contents(SecretariatTraining::file($id,'vtt')));
            $this->assertGreaterThan(4,$lesson['duration_seconds']);
            $this->assertGreaterThan(0,$lesson['steps']);
        }
    }

    public function test_training_catalog_limits_roles_and_serves_only_allowlisted_media(): void
    {
        $company=Company::factory()->create();
        $executor=User::factory()->create(['is_active'=>true]);
        $outsider=User::factory()->create(['is_active'=>true]);
        SecretariatMembership::forceCreate(['company_id'=>$company->id,'user_id'=>$executor->id,'role'=>SecretariatRole::Executor,'is_active'=>true]);
        $this->assertCount(26,config('secretariat-training'));
        $this->assertArrayHasKey('01',SecretariatTraining::available($executor));
        $this->assertArrayNotHasKey('03',SecretariatTraining::available($executor));
        $this->assertArrayNotHasKey('07',SecretariatTraining::available($executor));
        $this->actingAs($executor)->get('/admin/management-secretariat-training')->assertOk()->assertSee('مرکز آموزش ویدیویی');
        $this->actingAs($outsider)->get('/admin/management-secretariat-training')->assertForbidden();
        $this->actingAs($executor)->get('/management-secretariat/training/07/mp4')->assertForbidden();
        $this->actingAs($executor)->get('/management-secretariat/training/01/php')->assertNotFound();
        $response=$this->actingAs($executor)->get('/management-secretariat/training/01/mp4');
        $response->assertStatus(SecretariatTraining::ready('01')?200:404);
        if (SecretariatTraining::ready('01')) {
            $response->assertHeader('Content-Type','video/mp4');
            $this->actingAs($executor)->get('/management-secretariat/training/01/mp4',['Range'=>'bytes=0-63'])
                ->assertStatus(206)->assertHeader('Content-Range','bytes 0-63/'.filesize(SecretariatTraining::file('01','mp4')));
            $this->actingAs($executor)->get('/management-secretariat/training/01/vtt')->assertOk()->assertHeader('Content-Type','text/vtt; charset=utf-8');
            SecretariatMembership::where('user_id',$executor->id)->update(['is_active'=>false]);
            $this->actingAs($executor)->get('/management-secretariat/training/01/mp4',['Range'=>'bytes=0-63'])->assertForbidden();
        }
    }
}
