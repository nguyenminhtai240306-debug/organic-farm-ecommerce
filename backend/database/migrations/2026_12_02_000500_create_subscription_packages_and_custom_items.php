<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('subscription_packages', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('badge', 50)->nullable();
            $table->text('description')->nullable();
            $table->decimal('price_per_delivery', 12, 2);
            $table->decimal('weight_per_delivery', 8, 2)->default(1);
            $table->json('items');
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            if (!Schema::hasColumn('subscriptions', 'subscription_package_id')) {
                $table->foreignId('subscription_package_id')
                    ->nullable()
                    ->after('customer_id')
                    ->constrained('subscription_packages')
                    ->nullOnDelete();
            }
            if (!Schema::hasColumn('subscriptions', 'is_custom')) {
                $table->boolean('is_custom')
                    ->default(false)
                    ->after('package_name');
            }
            if (!Schema::hasColumn('subscriptions', 'selected_products')) {
                $table->json('selected_products')
                    ->nullable()
                    ->after('delivery_days');
            }
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            if (Schema::hasColumn('subscriptions', 'subscription_package_id')) {
                $table->dropConstrainedForeignId('subscription_package_id');
            }
            foreach (['selected_products', 'is_custom'] as $column) {
                if (Schema::hasColumn('subscriptions', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::dropIfExists('subscription_packages');
    }
};
