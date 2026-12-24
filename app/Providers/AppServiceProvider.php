<?php

namespace App\Providers;

use App\Access\SecondFactor;
use App\Data\DataModel;
use App\Data\TableTexts;
use App\Models\User;
use EduKSX\Core\Access\Abilities;
use EduKSX\Core\Auth\LocalLogin;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Data\DataClasses;
use EduKSX\Core\Data\Descriptions;
use EduKSX\Core\Database\TableKinds;
use EduKSX\Core\Settings\Settings;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());
        DataClasses::define(DataModel::classes());
        TableKinds::define(TableTexts::kinds());
        Descriptions::define(TableTexts::descriptions());
        // Rechte über Rollen der Datenbank des Moduls (KONZEPT-ROLLEN RO1–RO3)
        Abilities::registerGates(fn ($user) => $user instanceof User ? $user->roleNames() : []);
        LocalLogin::register($this->app->make(Settings::class));
        StepUp::verifyUsing(fn (Authenticatable $user, string $code): bool => $user instanceof User && SecondFactor::verify($user, $code));
        StepUp::ownFactorUsing(fn (Authenticatable $user): bool => $user instanceof User && $user->hasSecondFactor());
    }
}
