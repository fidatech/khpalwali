<?php

namespace App\Models\Concerns;

use App\Models\AuditLog;

/** Writes who created, changed or deleted a record to the audit log. */
trait Audited
{
    public static function bootAudited(): void
    {
        static::created(fn ($model) => AuditLog::record('created', $model));
        static::updated(function ($model) {
            $changes = [];
            foreach ($model->getChanges() as $field => $new) {
                if (in_array($field, ['updated_at', 'password', 'remember_token'], true)) {
                    continue;
                }
                // private boxes (phones, addresses, names of women): the log says they changed, not what they hold
                $changes[$field] = in_array($field, $model->auditPrivate(), true) ? ['from' => '***', 'to' => '***'] : ['from' => $model->getOriginal($field), 'to' => $new];
            }
            if ($changes) {
                AuditLog::record('updated', $model, null, $changes);
            }
        });
        static::deleted(fn ($model) => AuditLog::record('deleted', $model));
    }

    /** @return list<string> boxes whose contents are never written to the log */
    public function auditPrivate(): array
    {
        return [];
    }

    /** Short name shown in the audit log. */
    public function auditLabel(): string
    {
        return (string) ($this->code ?? $this->name ?? $this->getKey());
    }
}
