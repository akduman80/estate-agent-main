<?php

namespace App\Http\Controllers;

use App\Models\ConsultantRequest;
use App\Services\ConsultantMembershipService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Danışmanlık talebine üyenin cevabı. Talep yalnız gönderildiği üyeye görünür; diğerleri 404 alır. */
class ConsultantRequestResponseController extends Controller
{
    public function show(Request $request, ConsultantRequest $consultantRequest): View
    {
        $this->authorizeTarget($request, $consultantRequest);

        return view('consultants.request-response', [
            'consultantRequest' => $consultantRequest->load('business.businessProfile'),
            'intent' => $request->query('yanit'),
            'result' => session('consultant_request_result'),
        ]);
    }

    public function accept(Request $request, ConsultantRequest $consultantRequest, ConsultantMembershipService $service): RedirectResponse
    {
        $this->authorizeTarget($request, $consultantRequest);

        return $this->respond(fn () => $service->accept($request->user(), $consultantRequest), $consultantRequest, 'accepted');
    }

    public function reject(Request $request, ConsultantRequest $consultantRequest, ConsultantMembershipService $service): RedirectResponse
    {
        $this->authorizeTarget($request, $consultantRequest);

        return $this->respond(fn () => $service->reject($request->user(), $consultantRequest), $consultantRequest, 'rejected');
    }

    private function respond(callable $action, ConsultantRequest $consultantRequest, string $result): RedirectResponse
    {
        try {
            $action();
        } catch (ValidationException $exception) {
            return redirect()->route('consultant-requests.show', $consultantRequest)
                ->withErrors(['request' => collect($exception->errors())->flatten()->first()]);
        }

        return redirect()->route('consultant-requests.show', $consultantRequest)->with('consultant_request_result', $result);
    }

    private function authorizeTarget(Request $request, ConsultantRequest $consultantRequest): void
    {
        abort_unless($consultantRequest->target_user_id !== null && (int) $consultantRequest->target_user_id === (int) $request->user()?->id, 404);
    }
}
