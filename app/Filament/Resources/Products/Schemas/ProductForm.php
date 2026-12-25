<?php

namespace App\Filament\Resources\Products\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\FileUpload;

use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Toggle;

use App\Models\Product;
use Filament\Schemas\Schema;

class ProductForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('Nama Produk')
                ->required()
                ->maxLength(255),

            TextInput::make('sku')
                ->label('SKU / Kode')
                ->required()
                ->unique(ignoreRecord: true),

            Radio::make('image_source_type')
                ->label('Tipe Gambar')
                ->options([
                    'upload' => 'Upload Gambar PC',
                    'url' => 'URL Gambar Internet',
                ])
                ->default('upload')
                ->inline()
                ->live()
                ->columnSpanFull(),

            FileUpload::make('image_upload')
                ->label('Upload Foto Produk')
                ->image()
                ->disk('public')
                ->directory('products')
                ->visible(fn ($get) => $get('image_source_type') === 'upload')
                ->required(fn ($get) => $get('image_source_type') === 'upload')
                ->columnSpanFull(),

            TextInput::make('image_url_link')
                ->label('URL Foto Produk')
                ->url()
                ->placeholder('https://example.com/image.jpg')
                ->visible(fn ($get) => $get('image_source_type') === 'url')
                ->required(fn ($get) => $get('image_source_type') === 'url')
                ->columnSpanFull(),

            Select::make('product_type')
                ->label('Tipe Produk')
                ->options(fn () => \App\Models\ProductType::where('is_active', true)->pluck('name', 'code')->toArray())
                ->searchable()
                ->preload()
                ->required()
                ->createOptionForm([
                    TextInput::make('name')
                        ->label('Nama Tipe / Kategori')
                        ->required()
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn ($set, $state) => $set('code', strtoupper(\Illuminate\Support\Str::slug($state, '_')))),
                    TextInput::make('code')
                        ->label('Kode Tipe (Unik)')
                        ->required()
                        ->unique(\App\Models\ProductType::class, 'code'),
                    Select::make('color')
                        ->label('Warna Label')
                        ->options([
                            'primary' => 'Amber / Orange (Primary)',
                            'info' => 'Biru (Info)',
                            'success' => 'Hijau (Success)',
                            'warning' => 'Kuning (Warning)',
                            'danger' => 'Merah (Danger)',
                            'gray' => 'Abu-abu (Gray)',
                        ])
                        ->default('primary')
                        ->required(),
                ])
                ->createOptionUsing(function (array $data): string {
                    $type = \App\Models\ProductType::create([
                        'name' => $data['name'],
                        'code' => strtoupper($data['code']),
                        'color' => $data['color'] ?? 'primary',
                        'is_active' => true,
                    ]);
                    return $type->code;
                }),

            TextInput::make('unit')
                ->label('Satuan Eceran (Terkecil)')
                ->required()
                ->placeholder('pcs, sachet, botol, dll'),

            TextInput::make('price')
                ->label('Harga Jual Eceran (per satuan terkecil)')
                ->required()
                ->numeric()
                ->prefix('Rp ')
                ->placeholder('1000'),

            TextInput::make('cogs')
                ->label('Modal / HPP Eceran (per pcs)')
                ->required()
                ->numeric()
                ->prefix('Rp ')
                ->placeholder('667'),

            TextInput::make('pack_unit')
                ->label('Satuan Grosir / Pack (Opsional)')
                ->placeholder('Pack, Dus, Renteng, Slop')
                ->maxLength(50),

            TextInput::make('pack_size')
                ->label('Isi per Pack (pcs)')
                ->helperText('Contoh: 12 jika 1 pack berisi 12 pcs.')
                ->numeric()
                ->minValue(2)
                ->placeholder('12'),

            TextInput::make('pack_price')
                ->label('Harga Jual 1 Pack (Opsional)')
                ->helperText('Contoh: 10000 (harga otomatis aktif saat beli kelipatan isi pack).')
                ->numeric()
                ->prefix('Rp ')
                ->placeholder('10000'),

            TextInput::make('pack_cogs')
                ->label('Modal / HPP 1 Pack (Opsional)')
                ->helperText('Contoh: 8000 untuk modal 1 pack utuh.')
                ->numeric()
                ->prefix('Rp ')
                ->placeholder('8000'),

            TextInput::make('pack_sku')
                ->label('Barcode / SKU Khusus Pack (Opsional)')
                ->helperText('Jika bungkus pack punya barcode berbeda, scan di sini agar langsung +1 pack.')
                ->unique(ignoreRecord: true)
                ->maxLength(100),

            Textarea::make('description')
                ->label('Deskripsi')
                ->rows(3)
                ->columnSpanFull(),

            Toggle::make('is_enabled')
                ->label('Aktif / Dijual')
                ->required()
                ->default(true),
        ]);
    }
}