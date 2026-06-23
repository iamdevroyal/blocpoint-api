<?php

namespace App\Modules\Admin\Repositories;

use App\Repositories\RepositoryInterface;

/**
 * Contract for waitlist data access.
 */
interface WaitlistRepositoryInterface extends RepositoryInterface
{
    /**
     * Find a waitlist entry by email.
     *
     * @param  string  $email
     * @return \App\Modules\Admin\Models\Waitlist|null
     */
    public function findByEmail(string $email);
}
