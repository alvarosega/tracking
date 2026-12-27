<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('innovaciones')) {
            return;
        }

        Schema::create('innovaciones', function (Blueprint $table): void {
            $table->id();
            $table->string('titulo', 180);
            $table->string('marca', 100)->nullable();
            $table->string('categoria', 120)->nullable();
            $table->text('descripcion')->nullable();
            $table->decimal('precio_lista', 12, 2)->nullable();
            $table->decimal('precio_marcaje', 12, 2)->nullable();
            $table->string('mes_campana', 7)->index(); // YYYY-MM
            $table->date('fecha_inicio')->nullable();
            $table->date('fecha_fin')->nullable();
            $table->string('imagen_path', 255)->nullable();
            $table->string('modelo_3d_path', 255)->nullable();
            $table->unsignedBigInteger('modelo_3d_size_bytes')->nullable();
            $table->boolean('destacado')->default(false);
            $table->unsignedInteger('orden')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('innovaciones');
    }
};
