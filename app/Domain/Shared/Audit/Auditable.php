<?php

namespace App\Domain\Shared\Audit;

/**
 * Records created, updated and deleted events for a model in the audit trail.
 *
 * Hidden attributes (passwords, secrets, tokens) are recorded as "[redacted]" so the trail shows
 * that they changed without storing the value. Override auditExcludedAttributes() to leave noisy
 * attributes out entirely.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function (self $model): void {
            app(AuditLogger::class)->log($model->auditEventName('created'), $model, [], $model->auditValues($model->getAttributes()));
        });

        static::updated(function (self $model): void {
            $changes = $model->auditValues($model->getChanges());

            if ($changes === []) {
                return;
            }

            $old = [];
            foreach (array_keys($changes) as $key) {
                $old[$key] = $model->getOriginal($key);
            }

            app(AuditLogger::class)->log($model->auditEventName('updated'), $model, $model->auditValues($old), $changes);
        });

        static::deleted(function (self $model): void {
            app(AuditLogger::class)->log($model->auditEventName('deleted'), $model, $model->auditValues($model->getAttributes()));
        });
    }

    /**
     * Attributes never written to the audit trail for this model.
     *
     * @return list<string>
     */
    protected function auditExcludedAttributes(): array
    {
        return [];
    }

    protected function auditEventName(string $action): string
    {
        return str(class_basename($this))->snake()->append('.', $action)->toString();
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    protected function auditValues(array $values): array
    {
        $exclude = array_merge(['created_at', 'updated_at', 'remember_token'], $this->auditExcludedAttributes());
        $hidden = $this->getHidden();
        $clean = [];

        foreach ($values as $key => $value) {
            if (in_array($key, $exclude, true)) {
                continue;
            }

            if (in_array($key, $hidden, true)) {
                $clean[$key] = $value === null ? null : '[redacted]';

                continue;
            }

            $clean[$key] = $value instanceof \BackedEnum ? $value->value : $value;
        }

        return $clean;
    }
}
