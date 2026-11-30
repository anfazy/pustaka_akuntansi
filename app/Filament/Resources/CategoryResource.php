<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CategoryResource\Pages;
use App\Filament\Support\ProtectedDeleteAction;
use App\Models\Category;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class CategoryResource extends Resource
{
    protected static ?string $model = Category::class;

    protected static ?string $slug = 'kategori';

    protected static ?string $navigationIcon = 'heroicon-o-tag';

    protected static ?string $navigationLabel = 'Kategori';

    protected static ?int $navigationSort = 4;

    protected static bool $shouldRegisterNavigation = false;

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\TextInput::make('nama')
                    ->label('Nama Kategori')
                    ->required()
                    ->maxLength(255)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Set $set, ?string $state) => $set('slug', Str::slug($state ?? '')))
                    ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? ucwords(strtolower(trim($state))) : null),

                Forms\Components\TextInput::make('slug')
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('nama')
                    ->label('Nama Kategori')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('slug')
                    ->searchable(),
                Tables\Columns\TextColumn::make('books_count')
                    ->counts('books')
                    ->label('Jumlah Buku'),
            ])
            ->filters([
                //
            ])
            ->actions([
                Tables\Actions\EditAction::make()
                    ->label('Ubah'),
                ProtectedDeleteAction::configure(
                    Tables\Actions\DeleteAction::make(),
                    fn (Category $record): bool => $record->books()->exists(),
                    'Kategori Tidak Dapat Dihapus',
                    fn (Category $record): string => "Kategori \"{$record->nama}\" tidak dapat dihapus karena masih digunakan oleh buku yang terdaftar.",
                    'Hapus Kategori',
                    'Apakah kamu yakin ingin menghapus kategori ini?',
                ),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    ProtectedDeleteAction::configureBulk(
                        Tables\Actions\DeleteBulkAction::make(),
                        fn (Category $record): bool => $record->books()->exists(),
                        'Kategori',
                        'yang masih memiliki buku terdaftar tidak boleh dihapus.',
                        'Hapus Kategori Terpilih',
                        'Apakah kamu yakin ingin menghapus kategori yang dipilih?',
                    ),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCategories::route('/'),
            'create' => Pages\CreateCategory::route('/create'),
            'edit' => Pages\EditCategory::route('/{record}/edit'),
        ];
    }
}
