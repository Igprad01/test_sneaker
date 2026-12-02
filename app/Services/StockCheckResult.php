<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;

class StockCheckResult
{
    public string $status = 'ok';

    public ?Carbon $at = null;

    public ?\stdClass $item = null;

    public ?\stdClass $location = null;

    /** @var array<int, string> */
    public array $availableSkus = [];

    /** @var array<int, string> */
    public array $availableLocations = [];

    public ?string $firstOpening = null;

    public int $nullTimeCount = 0;

    /** @var Collection<int, \stdClass> */
    public Collection $ledger;

    public int $available = 0;

    public int $excluded = 0;

    public int $snapshots = 0;

    /** @var Collection<int, \stdClass> */
    public Collection $counts;

    /** @var array<int, array{count: \stdClass, comparable: bool, reasons: array<int, string>, program_qty: int|null, diff: int|null, moves: int}> */
    public array $comparisons = [];

    public function __construct()
    {
        $this->ledger = collect();
        $this->counts = collect();
    }
}
