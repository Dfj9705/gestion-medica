<?php

namespace App\Policies;

use App\Models\Branch;
use App\Models\PrivateDocument;
use App\Models\User;
use App\Services\BranchAccess;

class PrivateDocumentPolicy
{
    public function __construct(private BranchAccess $access) {}

    public function viewAny(User $user, Branch $branch, string $module): bool
    {
        return $this->access->allows($user, $branch, 'documents.read', $module);
    }

    public function view(User $user, PrivateDocument $document, Branch $branch): bool
    {
        return $document->branch_id === $branch->id && $this->viewAny($user, $branch, $document->module);
    }

    public function create(User $user, Branch $branch, string $module): bool
    {
        return $this->access->allows($user, $branch, 'documents.create', $module);
    }

    public function export(User $user, Branch $branch, string $module): bool
    {
        return $this->viewAny($user, $branch, $module) && $this->access->allows($user, $branch, 'documents.export', $module);
    }
}
