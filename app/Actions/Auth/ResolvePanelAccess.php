<?php

namespace App\Actions\Auth;

use Filament\Facades\Filament;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Works out which panels the signed-in person may enter, by asking each panel
 * the same question its own middleware asks on every request:
 * FilamentUser::canAccessPanel(). Roles and permissions therefore stay decided
 * in one place (the models), and this class holds no role names.
 *
 * Both authentication guards are considered: staff sign in on `web`, students
 * on `student`.
 */
class ResolvePanelAccess
{
    /**
     * Panels are listed in this order on the "choose where to go" screen; a
     * panel not listed here goes last.
     *
     * @var array<string, array{label: string, description: string}>
     */
    private const PANELS = [
        'lumix' => ['label' => 'Lumix', 'description' => 'Manage schools, users, roles and permissions.'],
        'admin' => ['label' => 'School Admin', 'description' => 'Manage your school: staff, students, courses and sessions.'],
        'staff' => ['label' => 'Staff', 'description' => 'Courses, course registration, CBTs and results.'],
        'student' => ['label' => 'Student', 'description' => 'Your courses, registration and CBTs.'],
    ];

    /**
     * Guards a login can sign in to, in the order they are tried.
     *
     * @var array<int, string>
     */
    public const GUARDS = ['web', 'student'];

    /**
     * @return Collection<string, array{id: string, label: string, description: string, url: string, path: string}> keyed by panel id
     */
    public function accessiblePanels(): Collection
    {
        $panels = collect();

        foreach (self::GUARDS as $guard) {
            $user = Auth::guard($guard)->user();

            if (! $user instanceof FilamentUser) {
                continue;
            }

            foreach (Filament::getPanels() as $panel) {
                if ($panel->getAuthGuard() === $guard && $this->canEnter($user, $panel)) {
                    $panels->put($panel->getId(), $this->describe($panel));
                }
            }
        }

        $order = array_flip(array_keys(self::PANELS));

        return $panels->sortBy(fn (array $panel): int => $order[$panel['id']] ?? PHP_INT_MAX);
    }

    /**
     * The one panel to land on without being asked, if there is one: the only
     * panel available, or "School Admin" when it's among several (an Admin
     * who also holds a staff role is never asked to choose - the Staff-panel
     * screens they need, like CBTs, are reached from a link inside the Admin
     * panel instead). Null means there is a genuine choice to make.
     *
     * @param  Collection<string, array{id: string, label: string, description: string, url: string, path: string}>  $panels
     * @return array{id: string, label: string, description: string, url: string, path: string}|null
     */
    public function preferredPanel(Collection $panels): ?array
    {
        return $panels->get('admin') ?? ($panels->count() === 1 ? $panels->first() : null);
    }

    /**
     * Whether the signed-in person may open this URL after logging in: only
     * addresses inside a panel they can enter, or the student CBT screens
     * when signed in as a student. Anything else is ignored.
     */
    public function mayVisit(string $url): bool
    {
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
        $host = parse_url($url, PHP_URL_HOST);

        if ($host !== null && $host !== request()->getHost()) {
            return false;
        }

        foreach ($this->accessiblePanels() as $panel) {
            if ($path === $panel['path'] || str_starts_with($path, $panel['path'].'/')) {
                return true;
            }
        }

        return Auth::guard('student')->check() && ($path === 'cbt' || str_starts_with($path, 'cbt/'));
    }

    /**
     * Signs out every guard, so no half-signed-in session is left behind.
     */
    public function signOutEverywhere(): void
    {
        foreach (self::GUARDS as $guard) {
            Auth::guard($guard)->logout();
        }
    }

    protected function canEnter(Authenticatable&FilamentUser $user, Panel $panel): bool
    {
        return $user->canAccessPanel($panel);
    }

    /**
     * @return array{id: string, label: string, description: string, url: string, path: string}
     */
    protected function describe(Panel $panel): array
    {
        $known = self::PANELS[$panel->getId()] ?? null;

        return [
            'id' => $panel->getId(),
            'label' => $known['label'] ?? str($panel->getId())->headline()->toString(),
            'description' => $known['description'] ?? '',
            // a student's destination is the CBT screens directly, not the (mostly empty) panel
            // shell around them; "path" stays the panel's own, so /student/profile etc. still
            // count as visitable in mayVisit() below.
            'url' => $panel->getId() === 'student' ? route('student.cbt.index') : url($panel->getPath()),
            'path' => trim($panel->getPath(), '/'),
        ];
    }
}
