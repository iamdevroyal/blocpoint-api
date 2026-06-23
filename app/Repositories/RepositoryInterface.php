<?php

namespace App\Repositories;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Base repository interface for data access abstraction.
 *
 * All module repositories should extend this interface.
 * Enables future extraction to microservices by swapping
 * Eloquent implementations with API-based implementations.
 */
interface RepositoryInterface
{
    /**
     * Find a record by its primary key.
     *
     * @param  string  $id  UUID primary key
     * @return \Illuminate\Database\Eloquent\Model|null
     */
    public function find(string $id): ?Model;

    /**
     * Find a record by its primary key or throw an exception.
     *
     * @param  string  $id  UUID primary key
     * @return \Illuminate\Database\Eloquent\Model
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function findOrFail(string $id): Model;

    /**
     * Get all records.
     *
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function all(): Collection;

    /**
     * Get paginated records.
     *
     * @param  int  $perPage  Number of records per page
     * @return \Illuminate\Pagination\LengthAwarePaginator
     */
    public function paginate(int $perPage = 15): LengthAwarePaginator;

    /**
     * Create a new record.
     *
     * @param  array  $data  Attributes for the new record
     * @return \Illuminate\Database\Eloquent\Model
     */
    public function create(array $data): Model;

    /**
     * Update an existing record.
     *
     * @param  string  $id    UUID primary key
     * @param  array   $data  Attributes to update
     * @return \Illuminate\Database\Eloquent\Model
     */
    public function update(string $id, array $data): Model;

    /**
     * Delete a record by its primary key.
     *
     * @param  string  $id  UUID primary key
     * @return bool
     */
    public function delete(string $id): bool;
}
