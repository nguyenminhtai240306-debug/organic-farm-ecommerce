<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\SubscriptionPackage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class SubscriptionPackageController extends Controller
{
    /**
     * GET /api/v1/subscription-packages
     * Danh sách các gói định kỳ đang mở bán cho khách hàng lựa chọn.
     */
    public function index(): JsonResponse
    {
        $packages = SubscriptionPackage::query()
            ->where('is_active', true)
            ->orderByDesc('id')
            ->get()
            ->map(fn (SubscriptionPackage $pkg) => $this->formatPackage($pkg))
            ->values();

        return response()->json([
            'status' => 'success',
            'data'   => $packages,
        ], 200);
    }

    /**
     * GET /api/v1/farm/subscription-packages
     * Danh sách gói định kỳ dành cho Farm Staff & Admin quản lý.
     */
    public function farmIndex(): JsonResponse
    {
        $packages = SubscriptionPackage::query()
            ->with('creator:id,full_name')
            ->orderByDesc('id')
            ->get()
            ->map(fn (SubscriptionPackage $pkg) => $this->formatPackage($pkg))
            ->values();

        return response()->json([
            'status' => 'success',
            'data'   => $packages,
        ], 200);
    }

    /**
     * POST /api/v1/farm/subscription-packages
     * Farm Staff / Admin tạo gói định kỳ mới từ các sản phẩm đang có trong danh sách sản phẩm.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'               => ['required', 'string', 'max:150'],
            'badge'              => ['nullable', 'string', 'max:50'],
            'description'        => ['nullable', 'string', 'max:1000'],
            'price_per_delivery' => ['nullable', 'numeric', 'min:1000'],
            'items'              => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'distinct', 'exists:products,id'],
            'items.*.quantity'   => ['required', 'numeric', 'min:0.01'],
        ], [
            'name.required'             => 'Vui lòng nhập tên gói định kỳ.',
            'items.required'            => 'Vui lòng chọn ít nhất 1 sản phẩm đang có trong cửa hàng.',
            'items.min'                 => 'Vui lòng chọn ít nhất 1 sản phẩm đang có trong cửa hàng.',
            'items.*.product_id.distinct' => 'Mỗi sản phẩm trong gói chỉ được chọn 1 lần.',
            'price_per_delivery.min'    => 'Đơn giá mỗi lần giao phải từ 1.000đ trở lên.',
        ]);

        $resolved = self::resolveValidatedItems($validated['items']);
        $perDeliveryPrice = isset($validated['price_per_delivery']) && $validated['price_per_delivery'] !== ''
            ? round((float) $validated['price_per_delivery'], 0)
            : $resolved['calculated_price'];

        if ($perDeliveryPrice < 1000) {
            throw ValidationException::withMessages([
                'price_per_delivery' => ['Đơn giá mỗi lần giao phải từ 1.000đ trở lên.'],
            ]);
        }

        $package = SubscriptionPackage::query()->create([
            'name'                => trim($validated['name']),
            'badge'               => trim((string) ($validated['badge'] ?? '')) ?: null,
            'description'         => trim((string) ($validated['description'] ?? '')) ?: null,
            'price_per_delivery'  => $perDeliveryPrice,
            'weight_per_delivery' => $resolved['total_weight'],
            'items'               => $resolved['items'],
            'is_active'           => true,
            'created_by'          => $request->user()->id,
        ]);

        return response()->json([
            'status'  => 'success',
            'message' => "Đã tạo gói định kỳ \"{$package->name}\" thành công!",
            'data'    => $this->formatPackage($package->load('creator:id,full_name')),
        ], 201);
    }

    /**
     * DELETE /api/v1/farm/subscription-packages/{id}
     * Farm Staff / Admin xóa gói định kỳ khỏi danh sách mở bán.
     */
    public function destroy(int $id): JsonResponse
    {
        $package = SubscriptionPackage::query()->find($id);
        if (!$package) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Không tìm thấy gói định kỳ cần xóa.',
            ], 404);
        }

        $name = $package->name;
        $package->delete();

        return response()->json([
            'status'  => 'success',
            'message' => "Đã xóa gói định kỳ \"{$name}\" thành công.",
        ], 200);
    }

    /**
     * Kiểm tra và chuẩn hóa danh sách sản phẩm trong gói từ các sản phẩm đang kinh doanh.
     * Dùng chung cho cả gói Staff/Admin tạo và Gói tự chọn 4 sản phẩm của khách hàng.
     */
    public static function resolveValidatedItems(array $rawItems, string $errorField = 'items'): array
    {
        $productIds = array_map(fn ($item) => (int) $item['product_id'], $rawItems);
        $productsById = Product::query()
            ->where('is_active', true)
            ->whereIn('id', $productIds)
            ->get()
            ->keyBy('id');

        $normalizedItems = [];
        $calculatedPrice = 0.0;
        $totalQuantity = 0.0;

        foreach ($rawItems as $index => $rawItem) {
            $productId = (int) $rawItem['product_id'];
            /** @var Product|null $product */
            $product = $productsById->get($productId);

            if (!$product) {
                throw ValidationException::withMessages([
                    "{$errorField}.{$index}.product_id" => [
                        "Sản phẩm ID {$productId} không tồn tại hoặc đã ngừng kinh doanh.",
                    ],
                ]);
            }

            try {
                $qty = Product::validateQuantityForUnit(
                    (float) $rawItem['quantity'],
                    $product->unit,
                    "Số lượng \"{$product->name}\""
                );
            } catch (RuntimeException $e) {
                throw ValidationException::withMessages([
                    "{$errorField}.{$index}.quantity" => [$e->getMessage()],
                ]);
            }

            $basePrice = (float) $product->base_price;
            $linePrice = round($basePrice * $qty, 0);
            $calculatedPrice += $linePrice;
            $totalQuantity += $qty;

            $normalizedItems[] = [
                'product_id'    => $product->id,
                'name'          => $product->name,
                'unit'          => $product->unit,
                'base_price'    => $basePrice,
                'thumbnail_url' => $product->thumbnail_url,
                'quantity'      => $qty,
                'line_price'    => $linePrice,
            ];
        }

        return [
            'items'            => $normalizedItems,
            'calculated_price' => round($calculatedPrice, 0),
            'total_weight'     => round(max(0.5, $totalQuantity), 2),
        ];
    }

    private function formatPackage(SubscriptionPackage $package): array
    {
        $items = is_array($package->items) ? $package->items : [];

        return [
            'id'                  => $package->id,
            'name'                => $package->name,
            'badge'               => $package->badge,
            'description'         => $package->description,
            'price_per_delivery'  => (float) $package->price_per_delivery,
            'weight_per_delivery' => (float) $package->weight_per_delivery,
            'items'               => $items,
            'is_active'           => (bool) $package->is_active,
            'created_by_name'     => $package->creator?->full_name,
            'created_at'          => $package->created_at?->toIso8601String(),
        ];
    }
}
