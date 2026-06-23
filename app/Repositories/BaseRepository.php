<?php

namespace App\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Abstract Eloquent implementation of the base repository interface.
 *
 * Module repositories extend this class, specifying their model.
 * Provides standard CRUD operations with the Eloquent ORM.
 */
abstract class BaseRepository implements RepositoryInterface
{
    /**
     * Create a new repository instance.
     *
     * @param  \Illuminate\Database\Eloquent\Model  $model
     */
    public function __construct(protected Model $model)
    {
    }

    /**
     * Find a record by its primary key.
     *
     * @param  string  $id  UUID primary key
     * @return \Illuminate\Database\Eloquent\Model|null
     */
    public function find(string $id): ?Model
    {
        return $this->model->find($id);
    }

    /**
     * Find a record by its primary key or throw an exception.
     *
     * @param  string  $id  UUID primary key
     * @return \Illuminate\Database\Eloquent\Model
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function findOrFail(string $id): Model
    {
        return $this->model->findOrFail($id);
    }

    /**
     * Get all records.
     *
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function all(): Collection
    {
        return $this->model->all();
    }

    /**
     * Get paginated records.
     *
     * @param  int  $perPage  Number of records per page
     * @return \Illuminate\Pagination\LengthAwarePaginator
     */
    public function paginate(int $perPage = 15): LengthAwarePaginator
    {
        return $this->model->paginate($perPage);
    }

    /**
     * Create a new record.
     *
     * @param  array  $data  Attributes for the new record
     * @return \Illuminate\Database\Eloquent\Model
     */
    public function create(array $data): Model
    {
        return $this->model->create($data);
    }

    /**
     * Update an existing record.
     *
     * @param  string  $id    UUID primary key
     * @param  array   $data  Attributes to update
     * @return \Illuminate\Database\Eloquent\Model
     */
    public function update(string $id, array $data): Model
    {
        $record = $this->findOrFail($id);
        $record->update($data);

        return $record->fresh();
    }

    /**
     * Delete a record by its primary key.
     *
     * @param  string  $id  UUID primary key
     * @return bool
     */
    public function delete(string $id): bool
    {
        return (bool) $this->findOrFail($id)->delete();
    }
}
