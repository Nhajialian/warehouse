<?php

namespace Tests\Feature;

use App\Models\InventoryTransaction;
use App\Models\TransactionType;
use App\Models\User;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CounterpartyTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = BaseSeeder::class;

    private function makeDocument(string $number, ?string $counterparty): InventoryTransaction
    {
        return InventoryTransaction::create([
            'document_number' => $number,
            'document_date' => now()->toDateString(),
            'transaction_type_id' => TransactionType::where('code', 'transfer_out')->value('id'),
            'status' => 'pending_approval',
            'source' => 'manual',
            'counterparty' => $counterparty,
            'created_by' => User::first()->id,
        ]);
    }

    public function test_column_exists(): void
    {
        $this->assertTrue(Schema::hasColumn('inventory_transactions', 'counterparty'));
    }

    public function test_document_stores_counterparty(): void
    {
        $document = $this->makeDocument('TEST-1', 'انبار شعبه کرج');

        $this->assertSame('انبار شعبه کرج', $document->fresh()->counterparty);
    }

    public function test_counterparty_is_optional(): void
    {
        $document = $this->makeDocument('TEST-2', null);

        $this->assertNull($document->fresh()->counterparty);
    }
}