<?php

namespace App\Filament\Concerns;

use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnexpectedValueException;

/**
 * Serves the first page when the cursor of a table no longer fits its sort order.
 *
 * A cursor pagination link carries the values of the columns the table was sorted
 * by, and Laravel refuses a cursor that misses one of them. Cursors are handed out
 * in page addresses, so a change of the sort columns turns every link already
 * published — one in the browser history, in a search index or in a sent message —
 * into a page that fails instead of being displayed. Such a cursor cannot be
 * repaired: the table opens on the first page, which hands out a current cursor.
 */
trait RecoversFromStaleCursor
{
    /**
     * @param  Builder<Model>  $query
     * @return Paginator<int, mixed>|CursorPaginator<int, mixed>
     */
    protected function paginateTableQuery(Builder $query): Paginator|CursorPaginator
    {
        // The failed attempt may leave the query half constrained, while a cloned
        // builder copies the underlying query as well and stays untouched.
        $fallback = clone $query;

        try {
            return parent::paginateTableQuery($query);
        } catch (UnexpectedValueException) {
            $this->resetPage($this->getTablePaginationPageName());

            return parent::paginateTableQuery($fallback);
        }
    }
}
