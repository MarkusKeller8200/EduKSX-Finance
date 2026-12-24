<?php

namespace App\Providers;

use App\Data\DataModel;
use App\Models\User;
use EduKSX\Core\Access\Abilities;
use EduKSX\Core\Data\DataClasses;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());
        DataClasses::define(DataModel::classes());
        // Rechte über Rollen der Datenbank des Moduls (KONZEPT-ROLLEN RO1–RO3)
        Abilities::registerGates(fn ($user) => $user instanceof User ? $user->roleNames() : []);
    }
}
