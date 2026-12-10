<?php

namespace App\Filament;

/**
 * Answers whether the admin panel belongs to the running installation.
 *
 * The admin panel is the maintenance tool of the registry: it is served on the machine
 * that imports the decrees, while production runs only the public "user" panel. The
 * answer is therefore a property of the installation, not of an account.
 *
 * It is read in two places, and the two do different jobs:
 *
 * - AdminPanelProvider skips the registration of the panel, and Filament builds the
 *   routes of a panel only for the panels it knows. A production installation is left
 *   with no admin route and no admin Livewire endpoint at all, the login page included:
 *   "/admin" answers 404 like any other unknown address.
 * - User::canAccessPanel() repeats the check after authentication, which still holds
 *   when a route cache built on a development machine is deployed by mistake, and it
 *   also stops the login form itself, since Filament asks it before completing a sign-in.
 *
 * The test suite runs with APP_ENV=testing and exercises the panel, so it is the second
 * environment that has the panel; runningUnitTests() tells it apart from a deployed
 * installation, which never has that binding. When the registry gains moderators on
 * production, this method is the single place to add them.
 */
final class AdminPanelAvailability
{
    public static function isEnabled(): bool
    {
        return app()->isLocal() || app()->runningUnitTests();
    }
}
