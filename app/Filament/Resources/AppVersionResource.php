<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AppVersionResource\Pages;
use App\Models\AppVersion;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

class AppVersionResource extends Resource
{
    protected static ?string $model = AppVersion::class;

    protected static ?string $navigationIcon = 'heroicon-o-arrow-down-tray';

    protected static ?string $navigationLabel = 'Pad版本管理';

    protected static ?string $modelLabel = 'Pad版本';

    protected static ?string $pluralModelLabel = 'Pad版本管理';

    protected static ?string $navigationGroup = '设置';

    protected static ?int $navigationSort = 10;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Select::make('platform')
                    ->label('平台')
                    ->options(['android' => 'Android'])
                    ->default('android')
                    ->required()
                    ->native(false),
                Forms\Components\TextInput::make('version_name')
                    ->label('版本名')
                    ->placeholder('例如 1.0.2')
                    ->helperText('与 Flutter pubspec.yaml 中 + 号前的版本名一致。')
                    ->required()
                    ->maxLength(50),
                Forms\Components\TextInput::make('version_code')
                    ->label('版本号（versionCode）')
                    ->placeholder('例如 3')
                    ->helperText('与 Flutter pubspec.yaml 中 + 号后的数字一致，每次发布必须递增。')
                    ->required()
                    ->numeric()
                    ->minValue(1)
                    ->unique(
                        table: 'app_versions',
                        column: 'version_code',
                        modifyRuleUsing: fn (Unique $rule, Forms\Get $get) => $rule->where('platform', $get('platform') ?: 'android'),
                        ignoreRecord: true,
                    ),
                Forms\Components\FileUpload::make('apk_path')
                    ->label('APK 安装包')
                    ->disk('public')
                    ->directory('releases')
                    ->visibility('public')
                    ->maxSize(102400)
                    ->required()
                    ->helperText('最大 100MB；仅允许 .apk 后缀。不同浏览器识别的 MIME 可能不同，因此不限制 MIME。')
                    ->getUploadedFileNameForStorageUsing(
                        fn (Forms\Components\BaseFileUpload $component, \Livewire\Features\SupportFileUploads\TemporaryUploadedFile $file, Forms\Get $get): string => self::buildApkFileName($get('version_name'), $get('version_code'), $file)
                    )
                    ->rule(function (): \Closure {
                        return function (string $attribute, mixed $value, \Closure $fail): void {
                            if ($value instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile
                                || $value instanceof \Illuminate\Http\UploadedFile) {
                                if (strtolower($value->getClientOriginalExtension()) !== 'apk') {
                                    $fail('安装包必须是 .apk 文件。');
                                }

                                return;
                            }

                            if (is_string($value) && $value !== '' && ! str_ends_with(strtolower($value), '.apk')) {
                                $fail('已保存的安装包路径必须以 .apk 结尾。');
                            }
                        };
                    })
                    ->columnSpanFull(),
                Forms\Components\Textarea::make('release_notes')
                    ->label('更新说明')
                    ->placeholder('请输入本次版本更新内容，支持多行。')
                    ->rows(5)
                    ->columnSpanFull(),
                Forms\Components\Toggle::make('is_force')
                    ->label('强制更新')
                    ->helperText('开启后，旧版本门店设备必须升级才能继续使用。')
                    ->default(false),
                Forms\Components\Toggle::make('is_active')
                    ->label('立即发布')
                    ->helperText('关闭后不会被版本检测接口返回。')
                    ->default(true),
            ])
            ->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('version_code', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('version_name')
                    ->label('版本')
                    ->formatStateUsing(fn (AppVersion $record): string => $record->version_name.' ('.$record->version_code.')')
                    ->searchable(['version_name', 'version_code'])
                    ->weight('bold'),
                Tables\Columns\TextColumn::make('platform')
                    ->label('平台')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'android' ? 'Android' : $state),
                Tables\Columns\TextColumn::make('formatted_size')
                    ->label('文件大小'),
                Tables\Columns\TextColumn::make('release_notes')
                    ->label('更新说明')
                    ->limit(40)
                    ->wrap()
                    ->placeholder('—'),
                Tables\Columns\IconColumn::make('is_force')
                    ->label('强制更新')
                    ->boolean()
                    ->trueIcon('heroicon-o-exclamation-triangle')
                    ->falseIcon('heroicon-o-minus')
                    ->trueColor('danger')
                    ->falseColor('gray'),
                Tables\Columns\ToggleColumn::make('is_active')
                    ->label('已发布'),
                Tables\Columns\TextColumn::make('created_at')
                    ->label('发布时间')
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('is_active')
                    ->label('发布状态'),
                Tables\Filters\TernaryFilter::make('is_force')
                    ->label('强制更新'),
            ])
            ->actions([
                Tables\Actions\Action::make('downloadApk')
                    ->label('下载 APK')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('gray')
                    ->url(fn (AppVersion $record): ?string => $record->download_url)
                    ->openUrlInNewTab(),
                Tables\Actions\EditAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAppVersions::route('/'),
            'create' => Pages\CreateAppVersion::route('/create'),
            'edit' => Pages\EditAppVersion::route('/{record}/edit'),
        ];
    }

    private static function buildApkFileName(mixed $versionName, mixed $versionCode, \Livewire\Features\SupportFileUploads\TemporaryUploadedFile $file): string
    {
        $name = trim((string) $versionName);
        $code = trim((string) $versionCode);

        if ($name === '') {
            $name = 'unknown';
        }

        $safeName = preg_replace('/[^A-Za-z0-9._-]+/', '-', $name) ?? '';
        $safeName = trim($safeName, '.-_');
        if ($safeName === '') {
            $safeName = 'unknown';
        }

        $suffix = $code !== '' ? '-'.$code : '';

        return 'rhis-pad-v'.$safeName.$suffix.'.apk';
    }
}
