<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class PartCategory extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'parent_id',
    ];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function parts(): HasMany
    {
        return $this->hasMany(Part::class, 'category_id');
    }

    /**
     * Tìm nhóm theo tên, bỏ qua chữ hoa / thường và khoảng trắng thừa: "gầm  & phanh" chính là "Gầm & Phanh".
     */
    public static function findByName(?string $name, ?int $exceptId = null): ?self
    {
        $key = fn (?string $name): string => mb_strtolower(Str::squish((string) $name));

        return self::query()
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->orderBy('id')
            ->get()
            ->first(fn (self $category): bool => $key($category->name) === $key($name));
    }

    /**
     * Nhóm này và mọi nhóm nằm dưới nó: không nhóm nào trong số đó được làm nhóm cha của nó.
     *
     * @return list<int>
     */
    public function branchIds(): array
    {
        $ids = $level = [(int) $this->getKey()];

        while ($level !== []) {
            $level = self::query()->whereIn('parent_id', $level)->whereKeyNot($ids)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
            $ids = [...$ids, ...$level];
        }

        return $ids;
    }

    /**
     * Xóa nhóm là các mã trong nhóm mất nhóm (khóa ngoại đặt về trống), nên phải chuyển mã đi trước.
     */
    public function deleteBlocker(): ?string
    {
        $parts = $this->parts()->count();

        if ($parts > 0) {
            return "Nhóm \"{$this->name}\" còn {$parts} mã phụ tùng. Chuyển các mã này sang nhóm khác rồi mới xóa được.";
        }

        return $this->children()->exists() ? "Nhóm \"{$this->name}\" còn nhóm con. Chuyển nhóm con đi rồi mới xóa được." : null;
    }
}
