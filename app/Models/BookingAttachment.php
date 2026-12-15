<?php

namespace App\Models;

use App\Models\Concerns\HasCompositePrimaryKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class BookingAttachment extends Model
{
    use HasCompositePrimaryKey;

    private const EXTENSION_MIME_TYPES = [
        'pdf' => 'application/pdf',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];

    protected $table = 'booking_attachment';

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = ['booking_id', 'original_name'];

    protected $fillable = [
        'booking_id',
        'original_name',
        'stored_path',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'original_name';
    }

    public function resolveRouteBinding($value, $field = null): ?self
    {
        $bookingParam = request()->route('booking');
        $bookingIds = [];

        if ($bookingParam instanceof Booking) {
            $bookingIds[] = (int) $bookingParam->id;
            if ($bookingParam->parent_booking_id !== null) {
                $bookingIds[] = (int) $bookingParam->parent_booking_id;
            }
        } elseif ($bookingParam) {
            $bookingIds[] = (int) $bookingParam;
            $parentId = Booking::where('id', $bookingParam)->value('parent_booking_id');
            if ($parentId !== null) {
                $bookingIds[] = (int) $parentId;
            }
        }

        $query = $this->newQuery();
        if (! empty($bookingIds)) {
            $query->whereIn('booking_id', $bookingIds);
        }

        return $query->where('original_name', $value)->first();
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'booking_id');
    }

    public function getPathAttribute(): string
    {
        if (! empty($this->attributes['stored_path'])) {
            return $this->attributes['stored_path'];
        }

        return "booking_attachments/{$this->booking_id}/{$this->original_name}";
    }

    public function getMimeTypeAttribute(): ?string
    {
        if (Storage::disk('local')->exists($this->path)) {
            return Storage::disk('local')->mimeType($this->path);
        }

        $originalName = $this->original_name;
        if ($originalName === null) {
            $originalName = '';
        }

        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (isset(self::EXTENSION_MIME_TYPES[$ext])) {
            return self::EXTENSION_MIME_TYPES[$ext];
        }

        return 'application/octet-stream';
    }

    public function getSizeAttribute(): int
    {
        if (Storage::disk('local')->exists($this->path)) {
            return Storage::disk('local')->size($this->path);
        }

        return 0;
    }

    public function getFormattedSizeAttribute(): string
    {
        $bytes = (int) $this->size;
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1) . ' KB';
        }

        return $bytes . ' B';
    }

    public function getIsPdfAttribute(): bool
    {
        return $this->mime_type === 'application/pdf';
    }
}
