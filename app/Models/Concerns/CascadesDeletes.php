<?php

namespace App\Models\Concerns;

use App\Exceptions\DeleteRestrictedException;
use Illuminate\Support\Facades\DB;

/**
 * Mongo không có FOREIGN KEY ... ON DELETE CASCADE / SET NULL của schema SQL cũ, nên model tự thực hiện khi
 * `$model->delete()`. Chỉ áp dụng cho delete từng model (không cho `query->delete()` hàng loạt, vốn không có event).
 *
 * deleteRules(): ['restrict' => [[Model::class, 'fk']], 'cascade' => [...], 'nullify' => [...], 'pivots' => [['collection', 'fk']]]
 * 'restrict' (ON DELETE RESTRICT) được kiểm tra trước mọi thao tác và ném DeleteRestrictedException (409).
 */
trait CascadesDeletes
{
    abstract protected function deleteRules(): array;

    public function delete()
    {
        return DB::transaction(function () {
            $rules = $this->deleteRules();
            $id = $this->getKey();
            foreach ($rules['restrict'] ?? [] as [$model, $fk]) {
                if ($model::query()->where($fk, $id)->exists()) {
                    throw new DeleteRestrictedException(static::class, $model);
                }
            }
            foreach ($rules['cascade'] ?? [] as [$model, $fk]) {
                $model::query()->where($fk, $id)->get()->each->delete(); // từng model để cascade tiếp xuống con
            }
            foreach ($rules['pivots'] ?? [] as [$collection, $fk]) {
                DB::table($collection)->where($fk, $id)->delete();
            }
            foreach ($rules['nullify'] ?? [] as [$model, $fk]) {
                $model::query()->where($fk, $id)->update([$fk => null]);
            }

            return parent::delete();
        });
    }
}
