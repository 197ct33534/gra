<?php

namespace App\Filament\Resources\Users;

use App\Enums\UserRole;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Support\PhoneTable;
use App\Models\User;
use App\Services\PayrollService;
use BackedEnum;
use Closure;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Quản trị';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Nhân viên';

    protected static ?string $modelLabel = 'nhân viên';

    protected static ?string $pluralModelLabel = 'nhân viên';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('Họ tên')
                ->required()
                ->maxLength(255),
            TextInput::make('email')
                ->label('Email đăng nhập')
                ->email()
                ->required()
                ->rule(fn (?User $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    if (User::query()->whereEmailIs((string) $value)->when($record, fn (Builder $query) => $query->whereKeyNot($record->getKey()))->exists()) {
                        $fail('Email đăng nhập đã tồn tại trong hệ thống.');
                    }
                })
                ->maxLength(255),
            Select::make('role')
                ->label('Vai trò')
                ->options(UserRole::class)
                ->required()
                ->native(false)
                ->live()
                // Tự hạ quyền là mất luôn màn này, gara có thể không còn ai là chủ.
                ->disabled(fn (?User $record): bool => $record !== null && $record->is(User::current()))
                ->helperText(fn (?User $record): string => $record !== null && $record->is(User::current())
                    ? 'Không tự đổi vai trò của chính mình. Cần đổi thì nhờ một chủ gara khác.'
                    : 'Quản trị: xem giá vốn, lãi gộp, nhật ký. Cố vấn: tiếp nhận, báo giá, thu tiền. Kỹ thuật viên: xem lệnh và bảng điều phối, không thấy tiền.'),
            TextInput::make('commission_rate')
                ->label('% tiền công được hưởng (lương khoán)')
                ->numeric()
                ->minValue(0)
                ->maxValue(100)
                ->suffix('%')
                ->placeholder(fn (): string => 'Mặc định '.PayrollService::defaultRate().'%')
                ->helperText('Áp dụng cho hạng mục công không có mức khoán cố định.')
                ->visible(fn (Get $get): bool => in_array($get('role'), [UserRole::Technician, UserRole::Technician->value], true)),
            Select::make('branch_id')
                ->label('Chi nhánh')
                ->relationship('branch', 'name', fn (Builder $query, ?User $record): Builder => $query
                    ->where(fn (Builder $query): Builder => $query->where('is_active', true)->orWhere('id', $record?->branch_id)))
                ->searchable()
                ->preload()
                ->native(false)
                ->helperText('Chọn chi nhánh làm việc của nhân viên.'),
            Toggle::make('is_active')
                ->label('Đang làm việc')
                ->default(true)
                ->inline(false)
                ->disabled(fn (?User $record): bool => $record !== null && $record->is(User::current()))
                ->helperText('Tắt khi người này nghỉ: không đăng nhập được, không hiện khi chọn thợ hoặc cố vấn. Tên trên lệnh cũ và bảng lương vẫn giữ.'),
            TextInput::make('password')
                ->label('Mật khẩu')
                ->password()
                ->revealable()
                ->minLength(8)
                ->required(fn (mixed $livewire): bool => $livewire instanceof CreateRecord)
                ->dehydrated(fn (?string $state): bool => filled($state))
                ->helperText(fn (mixed $livewire): string => $livewire instanceof CreateRecord ? 'Từ 8 ký tự.' : 'Để trống nếu không đổi mật khẩu.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Họ tên')
                    // Điện thoại: email, chi nhánh ghi gọn dưới họ tên (CSS ẩn dòng này từ 768px).
                    ->description(fn (User $record): Htmlable => PhoneTable::summary([
                        $record->email,
                        $record->branch?->name,
                        $record->is_active ? null : 'Đã nghỉ',
                    ]))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('Email')
                    ->visibleFrom('md')
                    ->searchable(),
                TextColumn::make('role')
                    ->label('Vai trò')
                    ->badge()
                    ->color(fn (?UserRole $state): string => match ($state) {
                        UserRole::Admin => 'danger',
                        UserRole::ServiceAdvisor => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('is_active')
                    ->label('Tình trạng')
                    ->badge()
                    ->state(fn (User $record): string => $record->is_active ? 'Đang làm việc' : 'Đã nghỉ')
                    ->color(fn (User $record): string => $record->is_active ? 'success' : 'gray')
                    ->visibleFrom('md'),
                TextColumn::make('branch.name')
                    ->label('Chi nhánh')
                    ->placeholder('—')
                    ->visibleFrom('md')
                    ->toggleable(),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label('Tình trạng')
                    ->trueLabel('Đang làm việc')
                    ->falseLabel('Đã nghỉ'),
                SelectFilter::make('role')
                    ->label('Vai trò')
                    ->options(UserRole::class),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->defaultSort('name');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
