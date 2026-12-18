<?php

namespace App\Http\Controllers;

use App\Http\Requests\LibraryRequest;
use App\Models\Category;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ManagementController extends Controller
{
    public function index(LibraryRequest $request): Response
    {
        $filters = $request->validated();
        $categories = Category::withCount('books')
            ->when($filters['q'] ?? null, fn ($query, $q) => $query->where('name', 'like', "%{$q}%")
                ->orWhere('description', 'like', "%{$q}%"));

        match ($filters['sort'] ?? 'name') {
            'newest' => $categories->latest(),
            'oldest' => $categories->oldest(),
            default => $categories->orderBy('name'),
        };

        return Inertia::render('Categories', [
            'categories' => $categories->orderBy('id')->paginate(12)->withQueryString(),
            'filters' => (object) $filters,
        ]);
    }

    public function store(LibraryRequest $request): RedirectResponse
    {
        Category::create($request->validated());

        return back()->with('success', 'Category created.');
    }

    public function update(LibraryRequest $request, Category $category): RedirectResponse
    {
        $category->update($request->validated());

        return back()->with('success', 'Category updated.');
    }

    public function destroy(Category $category): RedirectResponse
    {
        DB::transaction(function () use ($category) {
            $category = Category::query()->lockForUpdate()->findOrFail($category->id);
            if ($category->books()->withTrashed()->exists()) {
                throw ValidationException::withMessages(['action' => 'This category is linked to catalog records. Move active books to another category first.']);
            }

            $category->delete();
        }, 3);

        return back()->with('success', 'Category deleted.');
    }

    public function users(LibraryRequest $request): Response
    {
        $filters = $request->validated();
        $users = User::select(['id', 'name', 'email', 'role', 'is_active', 'created_at'])
            ->withCount(['borrowings as active_loans' => fn ($query) => $query->where('status', 'borrowed')])
            ->when($filters['q'] ?? null, function ($query, string $search) {
                $memberId = User::idFromLibraryLookup($search);

                $query->where(fn ($match) => $match->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->when($memberId, fn ($match) => $match->orWhere(fn ($member) => $member
                        ->where('id', $memberId)->where('role', 'user'))));
            });

        if (in_array($filters['status'] ?? null, ['active', 'inactive'])) {
            $users->where('is_active', $filters['status'] === 'active');
        }

        match ($filters['sort'] ?? 'newest') {
            'name' => $users->orderBy('name'),
            'oldest' => $users->oldest(),
            default => $users->latest(),
        };

        return Inertia::render('Users', [
            'users' => $users->orderByDesc('id')->paginate(12)->withQueryString()->through(fn (User $user) => [
                ...$user->toArray(), 'library_card_number' => $user->role === 'user' ? $user->libraryCardNumber() : null,
            ]),
            'filters' => (object) $filters,
        ]);
    }

    public function setActive(LibraryRequest $request, User $user): RedirectResponse
    {
        abort_unless($user->role === 'user', 403);
        $active = $request->boolean('is_active');

        DB::transaction(function () use ($user, $active) {
            $member = User::query()->lockForUpdate()->findOrFail($user->id);
            $member->forceFill(['is_active' => $active])->save();
            if (! $active) {
                $member->forceFill(['remember_token' => Str::random(60)])->save();
                if (config('session.driver') === 'database') {
                    DB::connection(config('session.connection'))->table(config('session.table'))->where('user_id', $member->id)->delete();
                }
            }
        }, 3);

        return back()->with('success', $active ? 'Member account activated.' : 'Member account deactivated.');
    }
}
