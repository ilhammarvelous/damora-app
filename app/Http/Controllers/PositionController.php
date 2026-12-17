<?php

namespace App\Http\Controllers;

use App\Actions\Positions\CreatePosition;
use App\Actions\Positions\DeletePosition;
use App\Actions\Positions\UpdatePosition;
use App\Http\Requests\PositionRequest;
use App\Http\Resources\PositionResource;
use App\Models\Position;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PositionController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Position::class);

        $search = trim((string) $request->query('search', ''));

        $positions = Position::query()
            ->withCount('employees')
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn ($q) => $q->where('name', 'ilike', $like)->orWhere('description', 'ilike', $like));
            })
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('positions/index', [
            'positions' => PositionResource::collection($positions),
            'filters' => $request->only(['search']),
        ]);
    }

    public function store(PositionRequest $request, CreatePosition $action): RedirectResponse
    {
        $action->execute($request->user(), $request->validated());

        return back()->with('success', 'Jabatan berhasil ditambahkan.');
    }

    public function update(PositionRequest $request, Position $position, UpdatePosition $action): RedirectResponse
    {
        $action->execute($request->user(), $position, $request->validated());

        return back()->with('success', 'Jabatan berhasil diperbarui.');
    }

    public function destroy(Request $request, Position $position, DeletePosition $action): RedirectResponse
    {
        Gate::authorize('delete', $position);

        $action->execute($request->user(), $position);

        return back()->with('success', 'Jabatan berhasil dihapus.');
    }
}
