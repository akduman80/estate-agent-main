<?php

namespace App\Filament\Portal\Resources\ConsultantResource\Pages;

use App\Enums\UserRole;
use App\Filament\Portal\Resources\ConsultantResource;
use App\Filament\Resources\AgentConsultantResource;
use App\Models\AgentConsultant;
use Filament\Resources\Pages\Page;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;

/**
 * Eski "Ziyade Emlak Danışmanları" düzenleme adresi. Supervisor/admin aynı danışmanın
 * "Agent Danışmanları" düzenleme sayfasına yönlendirilir; diğerleri 404 alır.
 */
class EditConsultant extends Page
{
    protected static string $resource = ConsultantResource::class;

    protected static string $view = 'filament.portal.pages.redirect';

    public function mount(int|string $record): void
    {
        abort_unless(auth()->user()?->role === UserRole::SUPERVISOR, 404);

        $link = AgentConsultant::query()->where('consultant_id', $record)->where('status', 'active')->latest('assigned_at')->first();
        throw new HttpResponseException(new RedirectResponse($link
            ? AgentConsultantResource::getUrl('edit', ['record' => $link], panel: 'admin')
            : AgentConsultantResource::getUrl('index', panel: 'admin')));
    }
}
