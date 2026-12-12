<?php

namespace App\Filament\Resources\TeacherVerificationRequests;

use App\Actions\Teacher\DecideTeacherVerification;
use App\Filament\Resources\AdminResource;
use App\Filament\Resources\TeacherVerificationRequests\Pages\ManageTeacherVerificationRequests;
use App\Models\AcademicDomain;
use App\Models\TeacherVerificationRequest;
use App\Services\AcademicEmailChecker;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Les demandes de vérification prof : une personne dont l'adresse n'est
 * pas reconnue comme scolaire demande le rôle prof. On valide, on valide
 * en ajoutant le domaine, ou on refuse avec un motif. La personne reçoit
 * la réponse par email.
 */
class TeacherVerificationRequestResource extends AdminResource
{
    protected static ?string $model = TeacherVerificationRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?string $modelLabel = 'demande de vérification prof';

    protected static ?string $pluralModelLabel = 'demandes de vérification prof';

    protected static ?string $navigationLabel = 'Demandes prof';

    protected static string|\UnitEnum|null $navigationGroup = 'Communauté';

    protected static ?int $navigationSort = 2;

    public static function getNavigationBadge(): ?string
    {
        $count = TeacherVerificationRequest::query()->pending()->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('user.name')->label('Nom')
                ->formatStateUsing(fn (TeacherVerificationRequest $record) => trim(($record->user->first_name ?? '').' '.$record->user->name)),
            TextEntry::make('user.email')->label('Adresse')->copyable(),
            TextEntry::make('institution')->label('Établissement'),
            TextEntry::make('locale')->label('Langue'),
            TextEntry::make('user.email_verified_at')->label('Email confirmé')
                ->formatStateUsing(fn ($state) => $state ? 'Oui' : 'Non')->placeholder('Non'),
            TextEntry::make('created_at')->label('Demandé le')->dateTime('d/m/Y H:i'),
            TextEntry::make('message')->label('Message')->placeholder('Aucun')->columnSpanFull()
                ->extraAttributes(['style' => 'white-space: pre-wrap']),
            TextEntry::make('status')->label('État')
                ->formatStateUsing(fn (string $state) => TeacherVerificationRequest::STATUS_LABELS[$state] ?? $state),
            TextEntry::make('decision_note')->label('Motif ou note')->placeholder('Aucun'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('user'))
            ->columns([
                TextColumn::make('status')->label('État')->badge()
                    ->formatStateUsing(fn (string $state) => TeacherVerificationRequest::STATUS_LABELS[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        TeacherVerificationRequest::APPROVED => 'success',
                        TeacherVerificationRequest::REJECTED => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('user.email')->label('Adresse')->searchable(),
                TextColumn::make('institution')->label('Établissement')->searchable()->wrap(),
                TextColumn::make('created_at')->label('Demandé le')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')->label('État')->options(TeacherVerificationRequest::STATUS_LABELS)->default(TeacherVerificationRequest::PENDING),
            ])
            ->recordActions([
                ViewAction::make()->label('Lire'),
                Action::make('approve')
                    ->label('Valider')
                    ->icon(Heroicon::OutlinedCheck)
                    ->color('success')
                    ->visible(fn (TeacherVerificationRequest $record) => $record->isPending())
                    ->requiresConfirmation()
                    ->modalDescription('Le compte reçoit le rôle prof (dès que son email est confirmé) et un email de confirmation.')
                    ->action(function (TeacherVerificationRequest $record, DecideTeacherVerification $decide) {
                        $decide->approve($record, auth()->user());
                        Notification::make()->title('Demande validée')->success()->send();
                    }),
                Action::make('approveWithDomain')
                    ->label('Valider et ajouter le domaine')
                    ->icon(Heroicon::OutlinedAcademicCap)
                    ->color('success')
                    ->visible(fn (TeacherVerificationRequest $record) => $record->isPending()
                        && ! app(AcademicEmailChecker::class)->isAcademic($record->user->email))
                    ->fillForm(fn (TeacherVerificationRequest $record) => [
                        'pattern' => AcademicEmailChecker::domainOf($record->user->email),
                        'note' => 'Demande prof : '.$record->institution,
                    ])
                    ->schema([
                        TextInput::make('pattern')->label('Domaine')->required()->maxLength(255),
                        TextInput::make('country')->label('Pays')->maxLength(100),
                        TextInput::make('note')->label('Note')->maxLength(500),
                    ])
                    ->action(function (TeacherVerificationRequest $record, array $data, DecideTeacherVerification $decide, Action $action) {
                        $pattern = strtolower(trim((string) $data['pattern']));
                        $problem = AcademicDomain::problemWith($pattern)
                            ?? (AcademicDomain::query()->where('pattern', $pattern)->exists() ? 'Ce domaine est déjà dans la liste.' : null);
                        if ($problem !== null) {
                            Notification::make()->title('Domaine non ajouté')->body($problem)->danger()->send();
                            $action->halt();
                        }
                        AcademicDomain::query()->create([
                            'pattern' => $pattern, 'country' => $data['country'] ?: null,
                            'note' => $data['note'] ?: null, 'added_by' => auth()->id(),
                        ]);
                        $decide->approve($record, auth()->user());
                        Notification::make()->title('Demande validée, domaine ajouté')->success()->send();
                    }),
                Action::make('reject')
                    ->label('Refuser')
                    ->icon(Heroicon::OutlinedXMark)
                    ->color('danger')
                    ->visible(fn (TeacherVerificationRequest $record) => $record->isPending())
                    ->schema([
                        Textarea::make('reason')->label('Motif, envoyé à la personne')->required()->maxLength(500)->rows(3),
                    ])
                    ->action(function (TeacherVerificationRequest $record, array $data, DecideTeacherVerification $decide) {
                        $decide->reject($record, auth()->user(), (string) $data['reason']);
                        Notification::make()->title('Demande refusée')->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageTeacherVerificationRequests::route('/'),
        ];
    }
}
