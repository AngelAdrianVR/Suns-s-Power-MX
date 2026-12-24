<?php

use App\Models\Payment;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('payment_receptions', 'is_liquidation')) {
            Schema::table('payment_receptions', function (Blueprint $table) {
                $table->boolean('is_liquidation')->default(false)->after('method');
            });
        }

        $managementActions = ['gerencia_comercial', 'gerencia_operaciones'];

        // Recepciones legadas que quedaron pendientes de Gerencia con al menos una firma:
        // ahora basta una sola firma de Gerencia para pasar a Dirección (o a irregularidad).
        $legacy = DB::table('payment_receptions')
            ->whereIn('status', ['recibido', 'en_gerencia'])
            ->get();

        foreach ($legacy as $reception) {
            $signatures = DB::table('payment_reception_signatures')
                ->where('payment_reception_id', $reception->id)
                ->whereIn('action', $managementActions)
                ->orderBy('id')
                ->get();

            if ($signatures->isEmpty()) {
                continue;
            }

            $mismatch = $signatures->contains(function ($signature) {
                $meta = json_decode($signature->meta ?? '[]', true);

                return is_array($meta) && ($meta['amount_matches'] ?? true) === false;
            });

            $first = $signatures->first();

            if ($mismatch) {
                $notes = $signatures->map(function ($signature) {
                    $meta = json_decode($signature->meta ?? '[]', true);

                    return (is_array($meta) && ($meta['amount_matches'] ?? true) === false)
                        ? $signature->notes
                        : null;
                })->filter()->implode(' | ');

                DB::table('payment_receptions')->where('id', $reception->id)->update([
                    'amount_matches' => false,
                    'verified_by' => $first->user_id,
                    'verified_at' => $first->signed_at,
                    'irregularity_note' => $notes ?: 'El monto no coincide según la confirmación de Gerencia.',
                    'irregularity_registered_at' => $first->signed_at,
                    'status' => 'irregularidad',
                ]);
            } else {
                DB::table('payment_receptions')->where('id', $reception->id)->update([
                    'amount_matches' => true,
                    'verified_by' => $first->user_id,
                    'verified_at' => $first->signed_at,
                    'status' => 'en_confirmacion',
                ]);
            }
        }

        // Recepciones sin confirmación de Gerencia que ya tenían Payment (flujo anterior):
        // se revierten; el pago se crea hasta que Gerencia confirma (o Dirección en el caso especial).
        $pendingWithPayment = DB::table('payment_receptions')
            ->whereIn('status', ['recibido', 'en_gerencia', 'irregularidad'])
            ->whereNotNull('payment_id')
            ->get();

        foreach ($pendingWithPayment as $reception) {
            $paymentId = $reception->payment_id;

            DB::table('payment_installments')->where('payment_id', $paymentId)->update([
                'payment_id' => null,
                'status' => 'pending',
                'paid_amount' => 0,
                'paid_date' => null,
            ]);

            DB::table('media')
                ->where('model_type', Payment::class)
                ->where('model_id', $paymentId)
                ->delete();

            DB::table('payments')->where('id', $paymentId)->delete();

            DB::table('payment_receptions')->where('id', $reception->id)->update([
                'payment_id' => null,
            ]);
        }

        // Las notas del pago ya no deben mostrar el estatus de confirmación.
        $linked = DB::table('payment_receptions')->whereNotNull('payment_id')->get();

        foreach ($linked as $reception) {
            DB::table('payments')->where('id', $reception->payment_id)->update([
                'notes' => $reception->notes,
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payment_receptions', 'is_liquidation')) {
            Schema::table('payment_receptions', function (Blueprint $table) {
                $table->dropColumn('is_liquidation');
            });
        }
    }
};
