<?php

namespace App\Http\Controllers\Central;

use App\Exceptions\UserError;
use App\Http\Controllers\Controller;
use App\Models\Central\AdminLog;
use App\Models\Central\Tenant;
use App\Tenancy\TenantManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Throwable;

/**
 * The communities that use the system: open a new one, change its name or address, suspend it.
 * This panel shows nothing of what a community has registered, and has no way into it.
 */
class TenantController extends Controller
{
    public function index(Request $request): View
    {
        $term = trim((string) $request->query('q', ''));

        return view('central.tenants.index', ['term' => $term, 'tenants' => Tenant::query()
            ->when($term !== '', fn ($q) => $q->where(fn ($i) => $i->where('name', 'like', "%$term%")->orWhere('slug', 'like', "%$term%")->orWhere('domain', 'like', "%$term%")))
            ->orderBy('name')->paginate(25)->withQueryString()]);
    }

    public function create(): View
    {
        return view('central.tenants.form', ['tenant' => null]);
    }

    public function store(Request $request, TenantManager $manager): RedirectResponse
    {
        $data = $request->validate($this->rules(null) + [
            'slug' => ['required', 'string', 'regex:/^[a-z][a-z0-9-]{2,39}$/', Rule::notIn(config('tenancy.reserved_slugs')), Rule::unique(Tenant::class, 'slug')],
            'owner_name' => ['required', 'string', 'max:255'],
            'owner_email' => ['required', 'email', 'max:255'],
            'owner_password' => ['required', Password::min(8)],
        ]);

        $domain = strtolower($data['domain'] ?? '') ?: $data['slug'].'.'.config('tenancy.base_domain');
        if (Tenant::where('domain', $domain)->exists()) {
            throw new UserError(__('The address :domain is already used by another community.', ['domain' => $domain]));
        }

        try {
            $tenant = $manager->create($data);
        } catch (Throwable $e) {
            report($e);

            throw new UserError(__('The community could not be created. The log of the server says why.'));
        }
        AdminLog::record('created', $tenant);

        return redirect()->route('admin.tenants.index')->with('success', __(':name is ready at :domain.', ['name' => $tenant->name, 'domain' => $tenant->domain]));
    }

    public function edit(Request $request): View
    {
        return view('central.tenants.form', ['tenant' => Tenant::findOrFail($request->route('id'))]);
    }

    public function update(Request $request): RedirectResponse
    {
        $tenant = Tenant::findOrFail($request->route('id'));
        $data = $request->validate($this->rules($tenant));
        $data['domain'] = strtolower($data['domain'] ?? '') ?: $tenant->domain;
        $tenant->update($data);
        AdminLog::record('updated', $tenant);

        return redirect()->route('admin.tenants.index')->with('success', __(':name saved.', ['name' => $tenant->name]));
    }

    /** Suspend, reactivate or archive. A community that is not active cannot be opened by its users. */
    public function status(Request $request): RedirectResponse
    {
        $tenant = Tenant::findOrFail($request->route('id'));
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(Tenant::STATUSES))]]);
        $tenant->update($data);
        AdminLog::record($data['status'], $tenant);

        return back()->with('success', __(':name is now :status.', ['name' => $tenant->name, 'status' => __(Tenant::STATUSES[$data['status']])]));
    }

    private function rules(?Tenant $tenant): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'name_local' => ['nullable', 'string', 'max:150'],
            'domain' => ['nullable', 'string', 'max:190', 'regex:/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/i', Rule::notIn(config('tenancy.central_domains')), Rule::unique(Tenant::class, 'domain')->ignore($tenant?->id)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
