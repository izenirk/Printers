<?php

namespace Tests\Feature;

use App\Models\HardwareModel;
use App\Models\Maker;
use App\Models\Supply;
use App\Models\Type;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class TransferOperationDocumentValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_rejects_unsupported_documents(): void
    {
        $senior = $this->createSenior();
        $supply = $this->createSupply();

        $response = $this->actingAs($senior)->from(route('supplies.index'))->post(route('transfer-operations.store'), [
            'id_supply' => $supply->id,
            'quantity' => 1,
            'operation' => 'keeping',
            'document' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain'),
        ]);

        $response->assertSessionHasErrors('document');
    }

    public function test_it_accepts_pdf_document(): void
    {
        $senior = $this->createSenior();
        $supply = $this->createSupply();

        $response = $this->actingAs($senior)->from(route('supplies.index'))->post(route('transfer-operations.store'), [
            'id_supply' => $supply->id,
            'quantity' => 1,
            'operation' => 'keeping',
            'document' => UploadedFile::fake()->create('act.pdf', 10, 'application/pdf'),
        ]);

        $response->assertRedirect(route('supplies.index'));
        $response->assertSessionHasNoErrors();
    }

    public function test_it_accepts_csv_document(): void
    {
        $senior = $this->createSenior();
        $supply = $this->createSupply();

        $response = $this->actingAs($senior)->from(route('supplies.index'))->post(route('transfer-operations.store'), [
            'id_supply' => $supply->id,
            'quantity' => 1,
            'operation' => 'keeping',
            'document' => UploadedFile::fake()->create('data.csv', 10, 'text/csv'),
        ]);

        $response->assertRedirect(route('supplies.index'));
        $response->assertSessionHasNoErrors();
    }

    public function test_it_accepts_xlsx_document(): void
    {
        $senior = $this->createSenior();
        $supply = $this->createSupply();

        $response = $this->actingAs($senior)->from(route('supplies.index'))->post(route('transfer-operations.store'), [
            'id_supply' => $supply->id,
            'quantity' => 1,
            'operation' => 'keeping',
            'document' => UploadedFile::fake()->create(
                'report.xlsx',
                10,
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ),
        ]);

        $response->assertRedirect(route('supplies.index'));
        $response->assertSessionHasNoErrors();
    }

    public function test_it_accepts_xls_document(): void
    {
        $senior = $this->createSenior();
        $supply = $this->createSupply();

        $response = $this->actingAs($senior)->from(route('supplies.index'))->post(route('transfer-operations.store'), [
            'id_supply' => $supply->id,
            'quantity' => 1,
            'operation' => 'keeping',
            'document' => UploadedFile::fake()->create('report.xls', 10, 'application/vnd.ms-excel'),
        ]);

        $response->assertRedirect(route('supplies.index'));
        $response->assertSessionHasNoErrors();
    }

    private function createSenior(): User
    {
        return User::query()->create([
            'first_name' => 'С',
            'last_name' => 'Старший',
            'login' => 'senior_doc_'.random_int(1000, 9999),
            'role' => true,
        ]);
    }

    private function createSupply(): Supply
    {
        $maker = Maker::query()->create(['name' => 'TestMaker']);
        $type = Type::query()->create(['name' => 'Тонер', 'category' => Type::CATEGORY_SUPPLY]);
        $model = HardwareModel::query()->create([
            'name' => 'TN-TEST',
            'id_maker' => $maker->id,
            'id_type' => $type->id,
        ]);

        return Supply::query()->create([
            'quanity' => 5,
            'status_transfer' => 'keeping',
            'id_model' => $model->id,
        ]);
    }
}
