<?php

namespace Tests\Feature\Platform;

use App\Enums\PlatformRole;
use App\Enums\SignupRequestStatus;
use App\Models\PlatformAuditLog;
use App\Models\SignupRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * The landing requests reach the panel: counted beside the inbox's link,
 * listed by status, and moved on as they are handled.
 */
class SignupRequestInboxTest extends TestCase
{
    use RefreshDatabase;
    use WorksOnThePlatform;

    public function test_new_requests_are_counted_and_listed_first(): void
    {
        $new = $this->request('مولدات النور');
        $this->request('مولدات الأمل', SignupRequestStatus::Contacted);
        $this->signInToThePanel(PlatformRole::Support);

        $this->get($this->panel('/requests'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Platform/Requests/Index')
            ->where('newRequests', 1)
            ->where('filter', 'new')
            ->where('counts', ['contacted' => 1, 'new' => 1])
            ->has('requests.data', 1)
            ->where('requests.data.0.id', $new->id));

        $this->get($this->panel('/requests?status=contacted'))->assertInertia(fn (AssertableInertia $page) => $page->where('requests.data.0.company_name', 'مولدات الأمل'));
    }

    public function test_a_request_is_moved_on_as_it_is_handled(): void
    {
        $request = $this->request('مولدات النور');
        $this->signInToThePanel(PlatformRole::Support);

        $this->put($this->panel("/requests/{$request->id}"), ['status' => 'rejected'])->assertSessionHasNoErrors();
        $this->put($this->panel("/requests/{$request->id}"), ['status' => 'lost'])->assertSessionHasErrors('status');

        $this->assertSame(SignupRequestStatus::Rejected, $request->fresh()->status);
        $this->assertSameJson(['request' => 'مولدات النور', 'from' => 'new', 'to' => 'rejected'], PlatformAuditLog::query()->where('action', 'request.status')->sole()->details);
    }

    public function test_finance_does_not_see_the_requests_nor_their_count(): void
    {
        $request = $this->request('مولدات النور');
        $this->signInToThePanel(PlatformRole::Finance);

        $this->get($this->panel())->assertInertia(fn (AssertableInertia $page) => $page->where('newRequests', 0));
        $this->put($this->panel("/requests/{$request->id}"), ['status' => 'rejected'])->assertForbidden();
    }

    private function request(string $company, SignupRequestStatus $status = SignupRequestStatus::New): SignupRequest
    {
        $request = SignupRequest::query()->create(['company_name' => $company, 'contact_name' => 'أحمد', 'phone' => '0599000000']);
        $request->forceFill(['status' => $status])->save();

        return $request;
    }
}
