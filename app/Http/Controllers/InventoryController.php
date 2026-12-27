<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InventoryController {
    private const MAX_STOCK = 1000000;

    private function find(int $id): object {
        $product = DB::table('api_products')->where('id', $id)->first();
        abort_if(!$product, 404, 'Product not found');
        return $product;
    }

    private function resource(object $p): array {
        return [
            'id' => (int)$p->id, 'sku' => $p->sku, 'name' => $p->name,
            'category' => $p->category, 'price_cents' => (int)$p->price_cents,
            'stock' => (int)$p->stock, 'version' => (int)$p->version,
            'active' => (bool)$p->active, 'created_at' => $p->created_at,
            'updated_at' => $p->updated_at,
        ];
    }

    private function conflict(string $message) {
        return response()->json(['message' => $message], 409);
    }

    private function knownFields(Request $request, array $allowed): void {
        if (array_diff(array_keys($request->all()), $allowed)) {
            throw ValidationException::withMessages(['body' => ['Unexpected request fields.']]);
        }
    }

    public function index(Request $request) {
        $filters = $request->validate([
            'q' => 'sometimes|string|max:80', 'category' => 'sometimes|string|max:80',
            'active' => 'sometimes|in:0,1', 'per_page' => 'sometimes|integer|min:1|max:100',
            'page' => 'sometimes|integer|min:1|max:100000',
        ]);
        $query = DB::table('api_products')->where('active', (int)($filters['active'] ?? 1))->orderBy('id');
        if (isset($filters['category'])) $query->where('category', $filters['category']);
        if (isset($filters['q'])) {
            // Parameterized SQL; q is a substring search, not a raw SQL expression.
            $q = '%'.$filters['q'].'%';
            $query->where(function ($nested) use ($q) {
                $nested->where('name', 'like', $q)->orWhere('sku', 'like', $q);
            });
        }
        $page = $query->paginate($filters['per_page'] ?? 20)->withQueryString();
        $page->through(fn($product) => $this->resource($product));
        return response()->json($page);
    }

    public function show(int $id) {
        return response()->json(['data' => $this->resource($this->find($id))]);
    }

    public function store(Request $request) {
        $this->knownFields($request, ['sku','name','category','price_cents']);
        $data = $request->validate([
            'sku' => ['required','string','max:40','regex:/^[A-Za-z0-9_-]+$/D'],
            'name' => 'required|string|max:120',
            'category' => 'required|string|max:80',
            'price_cents' => 'required|integer|min:0|max:100000000',
        ]);
        $data['sku'] = Str::upper($data['sku']);
        $now = now();
        $inserted = DB::table('api_products')->insertOrIgnore($data + [
            'stock' => 0, 'version' => 1, 'active' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);
        if ($inserted !== 1) return $this->conflict('SKU already exists.');
        $product = DB::table('api_products')->where('sku', $data['sku'])->first();
        return response()->json(['data' => $this->resource($product)], 201)
            ->header('Location', url('/api/v1/products/'.$product->id));
    }

    public function update(Request $request, int $id) {
        $this->knownFields($request, ['name','category','price_cents','expected_version']);
        $data = $request->validate([
            'name' => 'sometimes|required|string|max:120',
            'category' => 'sometimes|required|string|max:80',
            'price_cents' => 'sometimes|required|integer|min:0|max:100000000',
            'expected_version' => 'required|integer|min:1|max:2000000000',
        ]);
        $version = (int)$data['expected_version'];
        unset($data['expected_version']);
        if (!$data) throw ValidationException::withMessages(['body' => ['At least one product field is required.']]);
        $this->find($id);
        $updated = DB::table('api_products')->where('id',$id)->where('active',true)
            ->where('version',$version)->update($data + ['version'=>$version+1,'updated_at'=>now()]);
        if ($updated !== 1) return $this->conflict('Product archived or modified; reload before retrying.');
        return $this->show($id);
    }

    public function movements(Request $request, int $id) {
        $this->find($id);
        $filters = $request->validate(['per_page'=>'sometimes|integer|min:1|max:100','page'=>'sometimes|integer|min:1|max:100000']);
        return response()->json(DB::table('api_stock_movements')->where('product_id',$id)
            ->orderByDesc('id')->paginate($filters['per_page'] ?? 20)->withQueryString());
    }

    public function move(Request $request, int $id) {
        $this->knownFields($request, ['delta','reason','expected_version']);
        $data = $request->validate([
            'delta' => 'required|integer|min:-1000000|max:1000000|not_in:0',
            'reason' => 'required|string|max:150',
            'expected_version' => 'required|integer|min:1|max:2000000000',
        ]);
        $delta = (int)$data['delta']; $version = (int)$data['expected_version'];
        if ($delta === 0) throw ValidationException::withMessages(['delta'=>['Stock movement cannot equal zero.']]);
        return DB::transaction(function () use ($data,$id,$delta,$version) {
            $product = $this->find($id);
            if (!(bool)$product->active || (int)$product->version !== $version)
                return $this->conflict('Product archived or modified; reload before retrying.');
            $next = (int)$product->stock + $delta;
            if ($next < 0 || $next > self::MAX_STOCK) return $this->conflict('Stock movement exceeds allowed stock.');
            $updated = DB::table('api_products')->where('id',$id)->where('version',$version)
                ->where('active',true)->update(['stock'=>$next,'version'=>$version+1,'updated_at'=>now()]);
            if ($updated !== 1) return $this->conflict('Product changed; reload before retrying.');
            $movementId = DB::table('api_stock_movements')->insertGetId([
                'product_id'=>$id, 'delta'=>$delta, 'stock_after'=>$next,
                'product_version'=>$version+1, 'reason'=>$data['reason'], 'created_at'=>now(),
            ]);
            $movement = DB::table('api_stock_movements')->where('id',$movementId)->first();
            return response()->json(['data'=>$movement,'product'=>$this->resource($this->find($id))],201);
        });
    }

    // Soft archive keeps the stock ledger, and only zero-stock products can be retired.
    public function destroy(Request $request, int $id) {
        $data = $request->validate(['expected_version'=>'required|integer|min:1|max:2000000000']);
        $version = (int)$data['expected_version'];
        $this->find($id);
        $updated = DB::table('api_products')->where('id',$id)->where('version',$version)
            ->where('active',true)->where('stock',0)
            ->update(['active'=>false,'version'=>$version+1,'updated_at'=>now()]);
        if ($updated !== 1) return $this->conflict('Archive requires active product, zero stock and current version.');
        return response()->noContent();
    }
}
