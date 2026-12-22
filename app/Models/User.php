<?php

declare(strict_types=1);

namespace App\Models;

use App\Providers\Filament\AccountPanelProvider;
use App\Providers\Filament\AdminPanelProvider;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * A person who signs in. The owner (`is_owner`) reaches the dashboard;
 * everyone with a verified address reaches the member area at /account.
 * `name` is the member's display name: the credit line on the events and
 * photos they share. A trusted member's submissions skip the review queue.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $password
 * @property bool $is_owner
 * @property bool $is_trusted
 * @property Carbon|null $email_verified_at
 * @property Carbon|null $created_at
 * @property-read Collection<int, Event> $submittedEvents
 * @property-read Collection<int, GalleryPhoto> $galleryPhotos
 */
#[Fillable(['name', 'email', 'password', 'is_owner', 'is_trusted'])]
#[Hidden(['password', 'remember_token'])]
final class User extends Authenticatable implements FilamentUser, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public function canAccessPanel(Panel $panel): bool
    {
        return match ($panel->getId()) {
            AdminPanelProvider::ID => $this->is_owner,
            AccountPanelProvider::ID => true,
            default => false,
        };
    }

    /**
     * @return array<string, string>
     */
    /**
     * The events this member shared.
     *
     * @return HasMany<Event, $this>
     */
    public function submittedEvents(): HasMany
    {
        return $this->hasMany(Event::class, 'submitted_by_id');
    }

    /**
     * The photos this member shared.
     *
     * @return HasMany<GalleryPhoto, $this>
     */
    public function galleryPhotos(): HasMany
    {
        return $this->hasMany(GalleryPhoto::class);
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_owner' => 'boolean',
            'is_trusted' => 'boolean',
        ];
    }
}
