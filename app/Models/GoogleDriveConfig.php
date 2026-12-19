<?php

namespace App\Models;

use App\Http\Traits\ModelOwnedByUserTrait;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property string $service_account_email
 * @property string $service_account_json
 * @property string $folder_id
 * @property string|null $folder_name
 * @property array<int, string>|null $post_import_actions
 * @property string|null $processed_folder_id
 * @property string|null $processed_folder_name
 * @property int $sync_interval_minutes
 * @property bool $enabled
 * @property \Illuminate\Support\Carbon|null $last_sync_at
 * @property string|null $last_error
 * @property int $error_count
 * @property list<array{id: string, name: string, reasons: array<string, string>}>|null $cleanup_failures Imported files that could not be removed from the folder
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read User $user
 * @method static \Database\Factories\GoogleDriveConfigFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GoogleDriveConfig newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GoogleDriveConfig newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GoogleDriveConfig query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GoogleDriveConfig whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GoogleDriveConfig whereEnabled($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GoogleDriveConfig whereErrorCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GoogleDriveConfig whereFolderId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GoogleDriveConfig whereFolderName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GoogleDriveConfig whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GoogleDriveConfig whereLastError($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GoogleDriveConfig whereLastSyncAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GoogleDriveConfig wherePostImportActions($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GoogleDriveConfig whereProcessedFolderId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GoogleDriveConfig whereProcessedFolderName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GoogleDriveConfig whereServiceAccountEmail($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GoogleDriveConfig whereServiceAccountJson($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GoogleDriveConfig whereSyncIntervalMinutes($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GoogleDriveConfig whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|GoogleDriveConfig whereUserId($value)
 * @mixin \Eloquent
 */
#[Hidden('service_account_json')]
#[Fillable('service_account_email', 'service_account_json', 'folder_id', 'folder_name', 'post_import_actions', 'processed_folder_id', 'processed_folder_name', 'sync_interval_minutes', 'enabled')]
class GoogleDriveConfig extends Model
{
    use HasFactory;
    use ModelOwnedByUserTrait;

    protected function casts(): array
    {
        return [
            'service_account_json' => 'encrypted',
            'post_import_actions' => 'array',
            'enabled' => 'boolean',
            'sync_interval_minutes' => 'integer',
            'last_sync_at' => 'datetime',
            'error_count' => 'integer',
            'cleanup_failures' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
