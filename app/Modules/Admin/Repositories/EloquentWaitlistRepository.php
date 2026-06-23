<?php

namespace App\Modules\Admin\Repositories;

use App\Modules\Admin\Models\Waitlist;
use App\Repositories\BaseRepository;
use Illuminate\Database\Eloquent\Model;

class EloquentWaitlistRepository extends BaseRepository implements WaitlistRepositoryInterface
{
    /**
     * EloquentWaitlistRepository constructor.
     *
     * @param  Waitlist  $model
     */
    public function __construct(Waitlist $model)
    {
        parent::__construct($model);
    }

    /**
     * Find a waitlist entry by email.
     *
     * @param  string  $email
     * @return Waitlist|null
     */
    public function findByEmail(string $email): ?Waitlist
    {
        return $this->model->where('email', $email)->first();
    }
}
