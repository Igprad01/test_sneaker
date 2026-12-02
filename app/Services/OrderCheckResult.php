<?php

namespace App\Services;

use Illuminate\Support\Collection;

class OrderCheckResult
{
    public string $status = 'ok';

    /** @var array<int, string> */
    public array $availableOrders = [];

    public ?\stdClass $order = null;

    public ?\stdClass $location = null;

    /** @var Collection<int, \stdClass> */
    public Collection $items;

    /** @var array<int, array{0: string, 1: string, 2: string, 3: string, 4: string, 5: int}> */
    public array $events = [];

    /** @var Collection<int, \stdClass> */
    public Collection $returns;

    /** @var Collection<int, \stdClass> */
    public Collection $proses;

    /** @var Collection<int, \stdClass> */
    public Collection $movements;

    public bool $cancelled = false;

    public bool $handedOver = false;

    public bool $packed = false;

    public bool $paid = false;

    public bool $unknownStatus = false;

    /** @var array{0: string, 1: array<int, string>} */
    public array $picking = ['BELUM BISA DIPASTIKAN', []];

    /** @var array{0: string, 1: array<int, string>} */
    public array $handover = ['BELUM BISA DIPASTIKAN', []];

    /** @var array<int, array{heading: string, lines: array<int, string>}> */
    public array $cancellation = [];

    /** @var array<int, string> */
    public array $dataNotes = [];

    public function __construct()
    {
        $this->items = collect();
        $this->returns = collect();
        $this->proses = collect();
        $this->movements = collect();
    }
}
