<?php

namespace Tests\Feature;

use App\Http\Controllers\SchoolController;
use App\Http\Requests\SchoolRequest;
use App\Http\Requests\SellerRegistrationRequest;
use App\Models\School;
use App\Rules\SchoolEmail;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class SchoolEmailDomainsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'email_domains_test', 'database.connections.email_domains_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        Schema::create('users', function (Blueprint $table) { $table->id(); $table->string('school_email')->nullable()->unique(); });
        Schema::create('schools', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->string('slug');
            $table->boolean('is_active'); $table->json('student_email_domains')->nullable();
            $table->string('meta_title')->nullable(); $table->text('meta_description')->nullable(); $table->integer('logo')->nullable();
            $table->timestamps();
        });
        School::create(['name' => 'Test University', 'slug' => 'test', 'is_active' => true, 'student_email_domains' => ['school.edu.ng', 'students.school.edu.ng']]);
        Cache::put('business_settings', collect());
    }

    public function test_exact_domains_are_required_and_unconfigured_or_inactive_schools_are_rejected(): void
    {
        $rule = new SchoolEmail(1);
        foreach (['student@school.edu.ng', 'student@students.school.edu.ng', 'Student@SCHOOL.EDU.NG'] as $email) {
            $this->assertTrue($rule->passes('school_email', $email));
        }
        foreach (['school.edu.ng@gmail.com', 'student@school.edu.ng.evil.com', 'student@evilschool.edu.ng', 'student@other.school.edu.ng', 'not-an-email'] as $email) {
            $this->assertFalse($rule->passes('school_email', $email));
        }
        $school = School::find(1);
        $school->student_email_domains = [];
        $school->save();
        $this->assertFalse($rule->passes('school_email', 'student@school.edu.ng'));
        $this->assertStringContainsString('not available', $rule->message());
        $school->student_email_domains = ['school.edu.ng'];
        $school->is_active = false;
        $school->save();
        $this->assertFalse($rule->passes('school_email', 'student@school.edu.ng'));
    }

    public function test_admin_input_normalizes_and_persists_multiple_domains_and_can_clear_them(): void
    {
        $request = DomainSchoolRequest::create('/', 'POST', ['student_email_domains' => "SCHOOL.edu.ng\n students.school.edu.ng, school.edu.ng"]);
        $request->normalizeDomains();
        $domains = $request->input('student_email_domains');
        $this->assertSame(['school.edu.ng', 'students.school.edu.ng'], $domains);
        $this->assertTrue(Validator::make(['student_email_domains' => $domains], $this->domainRules($request))->passes());
        $school = School::find(1);
        $school->student_email_domains = $domains;
        $school->save();
        $this->assertSame($domains, $school->fresh()->student_email_domains);
        $request = DomainSchoolRequest::create('/', 'POST', ['student_email_domains' => '']);
        $request->normalizeDomains();
        $this->assertSame([], $request->input('student_email_domains'));
    }

    public function test_admin_create_and_update_save_the_domain_configuration(): void
    {
        Cache::forever('translations-en', [
            'school_has_been_inserted_successfully' => 'School created',
            'school_has_been_updated_successfully' => 'School updated',
        ]);
        $controller = new SchoolController;
        $request = DomainSchoolRequest::create('/', 'POST', ['name' => 'New School', 'slug' => 'new-school', 'is_active' => true, 'student_email_domains' => 'STUDENTS.NEW.EDU.NG']);
        $request->normalizeDomains();
        $this->assertTrue($controller->store($request)->getData(true)['success']);
        $school = School::where('slug', 'new-school')->firstOrFail();
        $this->assertSame(['students.new.edu.ng'], $school->student_email_domains);
        $request = DomainSchoolRequest::create('/', 'POST', ['name' => 'New School', 'slug' => 'new-school', 'is_active' => true, 'student_email_domains' => '']);
        $request->normalizeDomains();
        $this->assertTrue($controller->update($request, $school->id)->getData(true)['success']);
        $this->assertSame([], $school->fresh()->student_email_domains);
    }

    public function test_admin_domain_configuration_rejects_urls_addresses_and_wildcards(): void
    {
        $request = new SchoolRequest;
        foreach (['https://school.edu.ng', '@school.edu.ng', '*.school.edu.ng', 'student@school.edu.ng', 'localhost', '-bad.school.edu.ng', 'school.edu.ng.'] as $domain) {
            $this->assertTrue(Validator::make(['student_email_domains' => [$domain]], $this->domainRules($request))->fails());
        }
    }

    public function test_registration_enforces_the_selected_school_for_students_only(): void
    {
        $request = SellerRegistrationRequest::create('/', 'POST', ['school_id' => 1]);
        $rules = ['school_email' => $request->rules()['school_email']];
        $this->assertTrue(Validator::make(['student_status' => 'student', 'school_email' => 'student@school.edu.ng'], $rules)->passes());
        $this->assertTrue(Validator::make(['student_status' => 'student', 'school_email' => 'student@gmail.com'], $rules)->fails());
        $this->assertTrue(Validator::make(['student_status' => 'non_student'], $rules)->passes());
    }

    public function test_duplicate_school_email_is_rejected_after_request_normalization(): void
    {
        \Illuminate\Support\Facades\DB::table('users')->insert(['school_email' => 'student@school.edu.ng']);
        $request = NormalizedSellerRegistrationRequest::create('/', 'POST', ['school_id' => 1, 'school_email' => ' STUDENT@SCHOOL.EDU.NG ']);
        $request->normalizeSchoolEmail();
        $this->assertSame('student@school.edu.ng', $request->input('school_email'));
        $rules = ['school_email' => $request->rules()['school_email']];
        $validator = Validator::make(['student_status' => 'student', 'school_email' => $request->input('school_email')], $rules);
        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('Unique', $validator->failed()['school_email']);
    }

    private function domainRules(SchoolRequest $request): array
    {
        return array_intersect_key($request->rules(), array_flip(['student_email_domains', 'student_email_domains.*']));
    }
}

class DomainSchoolRequest extends SchoolRequest
{
    public function normalizeDomains(): void
    {
        $this->prepareForValidation();
    }
}

class NormalizedSellerRegistrationRequest extends SellerRegistrationRequest
{
    public function normalizeSchoolEmail(): void
    {
        $this->prepareForValidation();
    }
}
