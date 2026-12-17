<?php

namespace App\Http\Controllers;

use App\Actions\Divisions\CreateDivision;
use App\Actions\Divisions\DeleteDivision;
use App\Actions\Divisions\UpdateDivision;
use App\Http\Requests\DivisionRequest;
use App\Http\Resources\DivisionResource;
use App\Models\Division;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class DivisionController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Division::class);

        $search = trim((string) $request->query('search', ''));

        $divisions = Division::query()
            ->withCount('employees')
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where('name', 'ilike', $like);
            })
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('divisions/index', [
            'divisions' => DivisionResource::collection($divisions),
            'filters' => $request->only(['search']),
        ]);
    }

    public function store(DivisionRequest $request, CreateDivision $action): RedirectResponse
    {
        $action->execute($request->user(), $request->validated());

        return back()->with('success', 'Divisi berhasil ditambahkan.');
    }

    public function update(DivisionRequest $request, Division $division, UpdateDivision $action): RedirectResponse
    {
        $action->execute($request->user(), $division, $request->validated());

        return back()->with('success', 'Divisi berhasil diperbarui.');
    }

    public function destroy(Request $request, Division $division, DeleteDivision $action): RedirectResponse
    {
        Gate::authorize('delete', $division);

        $action->execute($request->user(), $division);

        return back()->with('success', 'Divisi berhasil dihapus.');
    }
}
