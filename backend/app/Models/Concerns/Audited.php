<?php

namespace App\Models\Concerns;

use App\Audit\Audit;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Records created / updated / deleted / restored of a model in the audit trail when a signed-in user does it
 * (ADR-025). The entry holds only the attributes that changed (old → new); secrets are redacted by Audit.
 * Override auditLabel() for a readable summary and auditExcluded() for noisy columns.
 */
trait Audited
{
    public static function bootAudited(): void
    {
        static::created(fn ($m) => $m->auditChange('created', [], $m->getAttributes()));
        static::updated(fn ($m) => $m->auditChange('updated', $m->getOriginal(), $m->getChanges()));
        static::deleted(fn ($m) => $m->auditChange('deleted', $m->getAttributes(), []));

        if (in_array(SoftDeletes::class, class_uses_recursive(static::class), true)) {
            static::registerModelEvent('restored', fn ($m) => $m->auditChange('restored', [], []));
        }
    }

    /** Human label used in the summary, e.g. `Product “Coke”`. */
    public function auditLabel(): string
    {
        $name = $this->getAttribute('name') ?? $this->getAttribute('sku') ?? $this->getKey();

        return class_basename($this).' “'.$name.'”';
    }

    /**
     * @return list<string>
     */
    public function auditExcluded(): array
    {
        return ['created_at', 'updated_at', 'deleted_at'];
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    protected function auditChange(string $verb, array $before, array $after): void
    {
        $excluded = array_flip($this->auditExcluded());
        $after = array_diff_key($after, $excluded);
        // On update only the changed columns, with their previous values.
        $before = $verb === 'updated' ? array_intersect_key($before, $after) : array_diff_key($before, $excluded);

        if ($verb === 'updated' && $after === []) {
            return;
        }

        $summary = ucfirst($verb).' '.$this->auditLabel();
        if ($verb === 'updated') {
            $summary .= ' ('.implode(', ', array_keys($after)).')';
        }

        Audit::recordModelChange($this, $verb, $summary, $before, $after);
    }
}
