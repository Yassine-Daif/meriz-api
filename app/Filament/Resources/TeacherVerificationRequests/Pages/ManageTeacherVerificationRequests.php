<?php

namespace App\Filament\Resources\TeacherVerificationRequests\Pages;

use App\Filament\Resources\TeacherVerificationRequests\TeacherVerificationRequestResource;
use Filament\Resources\Pages\ManageRecords;

class ManageTeacherVerificationRequests extends ManageRecords
{
    protected static string $resource = TeacherVerificationRequestResource::class;

    protected function getHeaderActions(): array
    {
        // Une demande ne naît que dans l'application.
        return [];
    }
}
