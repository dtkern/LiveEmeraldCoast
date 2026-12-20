<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\User\CreateOwnerAction;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/**
 * `lec:owner owner@example.com --name="Jane Doe"`: creates the owner (or
 * promotes the user with that email). The password is asked, hidden.
 */
#[Signature('lec:owner {email : The owner\'s email} {--name= : The owner\'s name (default: the part of the email before @)}')]
#[Description('Create the site owner, or promote an existing user to owner')]
final class CreateOwnerCommand extends Command
{
    public function handle(CreateOwnerAction $createOwner): int
    {
        $email = (string) $this->argument('email');

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->error('That is not a valid email address.');

            return self::FAILURE;
        }

        $name = (string) ($this->option('name') ?: strstr($email, '@', true));
        $password = (string) $this->secret('Password');

        try {
            $owner = $createOwner->execute($email, $name, $password);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $messages) {
                foreach ($messages as $message) {
                    $this->error($message);
                }
            }

            return self::FAILURE;
        }

        $this->info("{$owner->email} is the owner and can sign in at /admin.");

        return self::SUCCESS;
    }
}
