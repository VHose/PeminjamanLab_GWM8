<?php

namespace App\Models\Concerns;

use DateTimeInterface;

trait HasCompositePrimaryKey
{
    protected function setKeysForSaveQuery($query)
    {
        $keys = $this->getKeyName();
        if (! is_array($keys)) {
            return parent::setKeysForSaveQuery($query);
        }

        $casts = $this->getCasts();

        foreach ($keys as $keyName) {
            $value = $this->getAttribute($keyName);
            $castType = null;
            if (isset($casts[$keyName])) {
                $castType = $casts[$keyName];
            }

            if ($value instanceof DateTimeInterface) {
                $query->whereDate($keyName, '=', $value->format('Y-m-d'));
            } elseif ($castType === 'date' || $castType === 'immutable_date') {
                $query->whereDate($keyName, '=', (string) $value);
            } else {
                $query->where($keyName, '=', $value);
            }
        }

        return $query;
    }

    protected function getKeyForSelectQuery()
    {
        $keys = $this->getKeyName();
        if (is_array($keys)) {
            return $this->getAttribute($keys[0]);
        }

        return parent::getKeyForSelectQuery();
    }

    public function fresh($with = [])
    {
        if (! $this->exists) {
            return null;
        }

        if (is_string($with)) {
            $relations = func_get_args();
        } else {
            $relations = $with;
        }

        $query = static::newModelQuery()->with($relations);

        return $this->setKeysForSaveQuery($query)->first();
    }

    public function refresh()
    {
        if (! $this->exists) {
            return $this;
        }

        $fresh = $this->fresh(array_keys($this->relations));
        if ($fresh) {
            $this->setRawAttributes($fresh->getAttributes(), true);
            $this->setRelations($fresh->getRelations());
        }

        return $this;
    }
}
