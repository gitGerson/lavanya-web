<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Catering;
use App\Models\Customer;
use App\Models\Discount;
use App\Models\Referral;
use App\Models\Transaction;
use App\Models\Vendor;
use App\Models\VendorCategories;
use App\Models\VendorRecord;
use App\Models\VendorVenue;
use App\Models\Venue;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class ReadOnlyResourceController extends Controller
{
    private const DEFAULT_PER_PAGE = 25;

    private const MAX_PER_PAGE = 50;

    /**
     * @var array<string, array{
     *     model: class-string<Model>,
     *     searchable: list<string>,
     *     filterable: list<string>,
     *     sortable: list<string>,
     *     includes: list<string>,
     * }>
     */
    private const RESOURCES = [
        'venues' => [
            'model' => Venue::class,
            'searchable' => ['nama', 'type', 'deskripsi'],
            'filterable' => ['type', 'is_active'],
            'sortable' => ['id', 'nama', 'type', 'harga', 'capacity', 'created_at', 'updated_at'],
            'includes' => ['vendors', 'caterings', 'discounts', 'referrals'],
        ],
        'caterings' => [
            'model' => Catering::class,
            'searchable' => ['nama', 'type', 'deskripsi'],
            'filterable' => ['type', 'is_active'],
            'sortable' => ['id', 'nama', 'type', 'base_price', 'buffet_price', 'created_at', 'updated_at'],
            'includes' => ['venues', 'discounts', 'referrals'],
        ],
        'vendors' => [
            'model' => Vendor::class,
            'searchable' => ['nama', 'deskripsi'],
            'filterable' => ['is_active', 'is_mandatory', 'is_all_venue', 'vendor_category_id'],
            'sortable' => ['id', 'nama', 'harga', 'created_at', 'updated_at'],
            'includes' => ['venues', 'vendorCategory', 'discounts', 'referrals'],
        ],
        'vendor-categories' => [
            'model' => VendorCategories::class,
            'searchable' => ['name'],
            'filterable' => [],
            'sortable' => ['id', 'name', 'created_at', 'updated_at'],
            'includes' => ['vendors'],
        ],
        'discounts' => [
            'model' => Discount::class,
            'searchable' => ['name', 'description'],
            'filterable' => ['is_active'],
            'sortable' => ['id', 'name', 'percentage', 'amount', 'start_date', 'end_date', 'created_at', 'updated_at'],
            'includes' => ['vendors', 'caterings', 'venues'],
        ],
        'referrals' => [
            'model' => Referral::class,
            'searchable' => ['referral_code', 'slug'],
            'filterable' => ['referral_code', 'slug'],
            'sortable' => ['id', 'referral_code', 'slug', 'created_at', 'updated_at'],
            'includes' => ['venues', 'vendors', 'caterings'],
        ],
        'customers' => [
            'model' => Customer::class,
            'searchable' => ['grooms_name', 'brides_name', 'refferal_code', 'phone_number'],
            'filterable' => ['refferal_code', 'wedding_date'],
            'sortable' => ['id', 'grooms_name', 'brides_name', 'wedding_date', 'guest_count', 'created_at', 'updated_at'],
            'includes' => ['transactions'],
        ],
        'transactions' => [
            'model' => Transaction::class,
            'searchable' => ['status', 'notes'],
            'filterable' => ['customer_id', 'catering_id', 'venue_id', 'status', 'transaction_date'],
            'sortable' => ['id', 'transaction_date', 'total_estimated_price', 'status', 'created_at', 'updated_at'],
            'includes' => ['customer', 'venue', 'vendors', 'vendorCatering', 'discounts'],
        ],
        'vendor-records' => [
            'model' => VendorRecord::class,
            'searchable' => ['notes'],
            'filterable' => ['transaction_id', 'vendor_id', 'is_mandatory'],
            'sortable' => ['id', 'estimated_price', 'created_at', 'updated_at'],
            'includes' => ['transaction', 'vendor'],
        ],
        'vendor-venues' => [
            'model' => VendorVenue::class,
            'searchable' => [],
            'filterable' => ['vendor_id', 'venue_id'],
            'sortable' => ['id', 'created_at', 'updated_at'],
            'includes' => [],
        ],
    ];

    /**
     * @return list<string>
     */
    public static function resourceNames(): array
    {
        return array_keys(self::RESOURCES);
    }

    public function endpoints(): JsonResponse
    {
        $resources = [];

        foreach (self::RESOURCES as $name => $config) {
            $resources[$name] = [
                'list' => "/api/v1/{$name}",
                'detail' => "/api/v1/{$name}/{id}",
                'includes' => $config['includes'],
                'filterable' => $config['filterable'],
                'searchable' => $config['searchable'],
                'sortable' => $config['sortable'],
            ];
        }

        return response()->json(['data' => $resources]);
    }

    public function index(Request $request, string $resource): JsonResponse
    {
        $config = self::RESOURCES[$resource] ?? null;
        if ($config === null) {
            return response()->json(['message' => 'Resource not found.'], 404);
        }

        /** @var class-string<Model> $modelClass */
        $modelClass = $config['model'];
        $query = $modelClass::query();

        $includes = $this->resolveIncludes($request, $config['includes']);
        if ($includes !== []) {
            $query->with($includes);
        }

        foreach ($config['filterable'] as $column) {
            if ($request->query->has($column)) {
                $value = $request->query($column);
                if ($value !== null && $value !== '') {
                    $query->where($column, $value);
                }
            }
        }

        $updatedSince = $request->query('updated_since');
        if (is_string($updatedSince) && $updatedSince !== '') {
            try {
                $since = Carbon::parse($updatedSince);
            } catch (Throwable) {
                return response()->json(['message' => 'Invalid updated_since timestamp.'], 422);
            }

            $query->where('updated_at', '>=', $since);
        }

        $search = $request->query('search');
        if (is_string($search) && trim($search) !== '' && $config['searchable'] !== []) {
            $term = '%'.trim($search).'%';
            $searchable = $config['searchable'];

            $query->where(function (Builder $sub) use ($searchable, $term): void {
                foreach ($searchable as $index => $column) {
                    if ($index === 0) {
                        $sub->where($column, 'like', $term);
                    } else {
                        $sub->orWhere($column, 'like', $term);
                    }
                }
            });
        }

        $this->applySort($request, $query, $config['sortable']);

        $perPage = (int) $request->query('per_page', (string) self::DEFAULT_PER_PAGE);
        $perPage = max(1, min($perPage, self::MAX_PER_PAGE));

        $paginator = $query->paginate($perPage);

        return response()->json([
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function show(Request $request, string $resource, string $id): JsonResponse
    {
        $config = self::RESOURCES[$resource] ?? null;
        if ($config === null) {
            return response()->json(['message' => 'Resource not found.'], 404);
        }

        /** @var class-string<Model> $modelClass */
        $modelClass = $config['model'];
        $query = $modelClass::query();

        $includes = $this->resolveIncludes($request, $config['includes']);
        if ($includes !== []) {
            $query->with($includes);
        }

        $record = $query->find($id);
        if ($record === null) {
            return response()->json(['message' => 'Resource not found.'], 404);
        }

        return response()->json(['data' => $record]);
    }

    /**
     * @param  list<string>  $allowed
     * @return list<string>
     */
    private function resolveIncludes(Request $request, array $allowed): array
    {
        $raw = $request->query('include');
        if (! is_string($raw) || trim($raw) === '' || $allowed === []) {
            return [];
        }

        $requested = array_map('trim', explode(',', $raw));

        return array_values(array_intersect($requested, $allowed));
    }

    /**
     * @param  Builder<Model>  $query
     * @param  list<string>  $allowed
     */
    private function applySort(Request $request, Builder $query, array $allowed): void
    {
        $sort = $request->query('sort');
        if (is_string($sort) && $sort !== '') {
            $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
            $column = ltrim($sort, '-');

            if (in_array($column, $allowed, true)) {
                $query->orderBy($column, $direction);

                return;
            }
        }

        if (in_array('updated_at', $allowed, true)) {
            $query->orderBy('updated_at', 'desc');
        } else {
            $query->orderBy('id', 'desc');
        }
    }
}
