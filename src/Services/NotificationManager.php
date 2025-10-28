<?php

declare(strict_types=1);

namespace NotifyManager\Services;

use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Support\Facades\Log;
use NotifyManager\Contracts\NotificationChannelInterface;
use NotifyManager\Contracts\NotificationManagerInterface;
use NotifyManager\DTOs\NotificationDTO;
use NotifyManager\DTOs\NotificationRuleDTO;
use NotifyManager\Models\NotificationLog;
use NotifyManager\Models\NotificationRule;
use NotifyManager\Models\NotificationUsage;

final class NotificationManager implements NotificationManagerInterface
{
    private array $channels = [];

    private string $rulesError = '';

    public function __construct(
        private ?TemplateService $templateService = null,
        private ?QueueService $queueService = null
    ) {}

    public function sendAsync(NotificationDTO $notification, ?int $delay = null): void
    {
        if (! $this->queueService || ! $this->queueService->isEnabled()) {
            throw new \RuntimeException('Queue service is not enabled');
        }

        $this->queueService->dispatch($notification, $delay);
    }

    public function sendAt(NotificationDTO $notification, \DateTimeInterface $when): void
    {
        if (! $this->queueService || ! $this->queueService->isEnabled()) {
            throw new \RuntimeException('Queue service is not enabled');
        }

        $this->queueService->dispatchAt($notification, $when);
    }

    public function send(NotificationDTO $notification): bool
    {
        try {
            if (! $this->shouldSend($notification)) {
                $this->logActivity($notification, 'blocked', $this->rulesError);

                return false;
            }

            $channel = $this->getChannel($notification->channel);
            if (! $channel) {
                $this->logActivity($notification, 'failed', 'Channel not found');

                return false;
            }

            if (! $channel->supports($notification) || ! $channel->validate($notification)) {
                $this->logActivity($notification, 'failed', 'Notification not supported or invalid');

                return false;
            }

            // Apply custom message from matching rule metadata if available
            // $customizedNotification = $this->applyCustomMessage($notification);

            $rule = current($notification->rules);
            $customizedNotification = $notification;

            $customMessage = $this->processMessageTemplate($rule->metadata->custom_message ?? $notification->message, $notification, $notification->metadata ?? []);

            $customizedNotification = new NotificationDTO(
                id: $customizedNotification->id,
                channel: $customizedNotification->channel,
                recipient: $customizedNotification->recipient,
                message: $customMessage ?? $notification->message,
                subject: $notification->subject,
                priority: $customizedNotification->priority,
                tags: $customizedNotification->tags,
                metadata: $customizedNotification->metadata,
                template: $customizedNotification->template,
                templateData: $customizedNotification->templateData
            );

            $cost = $this->calculateCost($customizedNotification);

            $this->recordUsage($customizedNotification, $cost);

            $result = $channel->send($customizedNotification);

            $updatedMetadata = array_merge($customizedNotification->metadata ?? [], [
                'message_id' => $channel->messageId ?? null,
                'uuid' => $channel->uuid ?? null,
            ]);
            
            // Update metadata with message_id and uuid without modifying readonly property
            $customizedNotification = new NotificationDTO(
                id: $customizedNotification->id,
                channel: $customizedNotification->channel,
                recipient: $customizedNotification->recipient,
                message: $customizedNotification->message,
                subject: $customizedNotification->subject,
                priority: $customizedNotification->priority,
                tags: $customizedNotification->tags,
                metadata: $updatedMetadata,
                template: $customizedNotification->template,
                templateData: $customizedNotification->templateData
            );

            $this->logActivity(
                $customizedNotification,
                $result ? 'sent' : 'failed',
                $result ? 'Successfully sent' : 'Failed to send'
            );

            return $result;
        } catch (\Throwable $e) {
            Log::error('Notification send failed', [
                'notification_id' => $notification->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            $this->logActivity($notification, 'error', $e->getMessage());

            return false;
        }
    }

    public function registerChannel(string $name, NotificationChannelInterface $channel): void
    {
        $this->channels[$name] = $channel;
    }

    public function getChannel(string $name): ?NotificationChannelInterface
    {
        return $this->channels[$name] ?? null;
    }

    public function createRule(NotificationRuleDTO $rule): int
    {
        try {
            $rule = NotificationRule::create($rule->toArray());

            return $rule->id ?? 0;
        } catch (\Throwable $e) {
            Log::error('Failed to create notification rule', [
                'rule_name' => $rule->name,
                'error' => $e->getMessage(),
            ]);

            return 0;
        }
    }

    public function shouldSend(NotificationDTO $notification): bool
    {
        $rules = ! empty($notification->rules) ? $notification->rules : NotificationRule::where('channel', $notification->channel)
            ->where('is_active', true)
            ->get();

        foreach ($rules as $rule) {
            if (! $this->evaluateRule($rule, $notification)) {
                return false;
            }
        }

        return true;
    }

    public function calculateCost(NotificationDTO $notification): float
    {
        $channel = $this->getChannel($notification->channel);
        if (! $channel) {
            return 0.0;
        }

        // Check if any rule defines a custom cost per message
        $rules = ! empty($notification->rules) ? $notification->rules : NotificationRule::where('channel', $notification->channel)
            ->where('is_active', true)
            ->get();

        $baseCost = $channel->getCostPerMessage();

        // Use custom cost from rule if available
        foreach ($rules as $rule) {
            if ($rule->cost_per_message !== null) {
                $baseCost = $rule->cost_per_message;
                break; // Use the first rule with custom cost
            }
        }

        $priorityMultipliers = config('notify-manager.monetization.priority_multipliers', [1 => 1.0, 2 => 1.5, 3 => 2.0]);

        $priorityMultiplier = $priorityMultipliers[$notification->priority] ?? 1.0;

        $lengthThreshold = config('notify-manager.monetization.length_multiplier_threshold', 160);

        $lengthMultiplier = config('notify-manager.monetization.length_multiplier', 1.2);

        $lengthMultiplier = strlen($notification->message) > $lengthThreshold ? $lengthMultiplier : 1.0;

        return $baseCost * $priorityMultiplier * $lengthMultiplier;
    }

    public function logActivity(NotificationDTO $notification, string $status, ?string $response = null): void
    {
        try {
            NotificationLog::create([
                'notification_id' => $notification->id,
                'channel' => $notification->channel,
                'recipient' => $notification->recipient,
                'message' => $notification->message,
                'status' => $status,
                'response' => $response,
                'metadata' => $notification->metadata,
                'sent_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to log notification activity', [
                'notification_id' => $notification->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function evaluateRule(NotificationRule $rule, NotificationDTO $notification): bool
    {
        // Check date range
        if ($rule->start_date && now()->lt($rule->start_date)) {
            $this->rulesError = "Current date is before the rule's start date.";

            return false;
        }

        if ($rule->end_date && now()->gt($rule->end_date)) {
            $this->rulesError = "Current date is after the rule's end date.";

            return false;
        }

        // Check allowed days
        if (! empty($rule->allowed_days) && ! in_array(now()->dayOfWeek, $rule->allowed_days)) {

            $this->rulesError = "Today is not in the rule's allowed days. Pemitted days: ".implode(', ', $rule->allowed_days).'. Today is: '.now()->dayOfWeek.'.';

            return false;
        }

        // Check allowed hours
        if (! empty($rule->allowed_hours) && ! in_array(now()->hour, $rule->allowed_hours)) {
            $this->rulesError = "Current hour is not in the rule's allowed hours. Permitted hours: ".implode(', ', $rule->allowed_hours).'. Current hour is: '.now()->hour.'.';

            return false;
        }

        // Check daily limit
        if ($rule->max_sends_per_day > 0) {
            $todaySends = NotificationLog::where('channel', $notification->channel)
                ->where('recipient', $notification->recipient)
                ->whereDate('sent_at', today())
                ->count();

            if ($todaySends >= $rule->max_sends_per_day) {
                $this->rulesError = 'Daily send limit reached. Max allowed: '.$rule->max_sends_per_day.', sent today: '.$todaySends.'.';

                return false;
            }
        }

        // Check hourly limit
        if ($rule->max_sends_per_hour > 0) {
            $hourSends = NotificationLog::where('channel', $notification->channel)
                ->where('recipient', $notification->recipient)
                ->where('sent_at', '>=', now()->subHour())
                ->count();

            if ($hourSends >= $rule->max_sends_per_hour) {
                $this->rulesError = 'Hourly send limit reached. Max allowed: '.$rule->max_sends_per_hour.', sent in the last hour: '.$hourSends.'.';

                return false;
            }
        }

        // Evaluate custom conditions
        return $this->evaluateConditions($rule->conditions, $notification);
    }

    private function evaluateConditions(array $conditions, NotificationDTO $notification): bool
    {
        foreach ($conditions as $condition) {
            $field = $condition['field'] ?? '';
            $operator = $condition['operator'] ?? '=';
            $value = $condition['value'] ?? '';

            $notificationValue = $this->getNotificationFieldValue($notification, $field);

            if (! $this->compareValues($notificationValue, $operator, $value)) {
                return false;
            }
        }

        return true;
    }

    private function getNotificationFieldValue(NotificationDTO $notification, string $field): mixed
    {
        return match ($field) {
            'recipient' => $notification->recipient,
            'message' => $notification->message,
            'priority' => $notification->priority,
            'subject' => $notification->subject,
            'tags' => $notification->tags,
            'created_at' => now(),
            'current_date' => now()->startOfDay(),
            'current_time' => now(),
            default => $notification->metadata[$field] ?? null,
        };
    }

    private function compareValues(mixed $left, string $operator, mixed $right): bool
    {
        return match ($operator) {
            '=' => $left == $right,
            '!=' => $left != $right,
            '>' => $left > $right,
            '<' => $left < $right,
            '>=' => $left >= $right,
            '<=' => $left <= $right,
            'contains' => str_contains(implode(', ', (array) $left), (string) $right),
            'not_contains' => ! str_contains(implode(', ', (array) $left), (string) $right),
            'in' => in_array($left, (array) $right),
            'not_in' => ! in_array($left, (array) $right),
            'date_is' => $this->compareDateCondition($left, $right),
            'date_before' => $this->compareDateCondition($left, $right, '<'),
            'date_after' => $this->compareDateCondition($left, $right, '>'),
            'date_between' => $this->compareDateBetween($left, $right),
            default => false,
        };
    }

    private function recordUsage(NotificationDTO $notification, float $cost): void
    {
        try {
            NotificationUsage::create([
                'notification_id' => $notification->id,
                'channel' => $notification->channel,
                'cost' => $cost,
                'used_at' => now(),
                'metadata' => [
                    'recipient' => $notification->recipient,
                    'priority' => $notification->priority,
                    'message_length' => strlen($notification->message),
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to record notification usage', [
                'notification_id' => $notification->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Compare date conditions with support for D+N and D-N formats
     * $left = data de vencimento (due_date)
     * $right = regra D+N ou D-N
     * Calcula: due_date + N dias (ou - N dias) e compara com hoje
     */
    private function compareDateCondition(mixed $left, mixed $right, string $operator = '='): bool
    {
        try {
            // Parse a data de vencimento (left)
            $dueDate = clone $this->parseDate($left);
            if (! $dueDate) {
                return false;
            }

            // Se right é D+N ou D-N, aplicar a operação na data de vencimento
            if (is_string($right) && preg_match('/^D([+-])(\d+)$/', $right, $matches)) {
                $operator_sign = $matches[1];
                $days = (int) $matches[2];

                if ($days === 0) {
                    return now()->startOfDay() == $dueDate->startOfDay();
                }

                // Calcular a data alvo: due_date + N ou due_date - N
                $targetDate = $operator_sign === '+'
                    ? $dueDate->addDays($days)->startOfDay()
                    : $dueDate->subDays($days)->startOfDay();

                return $targetDate->equalTo(now()->startOfDay());
            }
        } catch (\Throwable $e) {
            Log::error('Error comparing date condition', [
                'left' => $left,
                'right' => $right,
                'operator' => $operator,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Compare if date is between two dates
     */
    private function compareDateBetween(mixed $date, string $daterule): bool
    {

        try {
            $checkDate = $this->parseDate($date);
            $startDate = $this->parseDate($daterule);
            $endDate = $this->parseDate('now');

            if (! $checkDate || ! $startDate || ! $endDate) {
                return false;
            }

            return $checkDate->between($startDate, $endDate);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Parse date with support for D+N and D-N formats
     * Examples: D+1, D+5, D-2, 2025-01-01, today, tomorrow
     */
    private function parseDate(mixed $date, ?Carbon $baseDate = null): ?\Carbon\Carbon
    {
        try {
            if ($date instanceof \Carbon\Carbon) {
                return $date;
            }

            if ($date instanceof \DateTimeInterface) {
                return \Carbon\Carbon::instance($date);
            }

            if (! is_string($date)) {
                return null;
            }

            // Set default base date if not provided
            if ($baseDate === null) {
                $baseDate = now()->startOfDay();
            }

            // Handle D+N and D-N formats
            if (preg_match('/^D([+-])(\d+)$/', $date, $matches)) {
                $operator = $matches[1];
                $days = (int) $matches[2];

                return $operator === '+'
                    ? $baseDate->copy()->addDays($days)
                    : $baseDate->copy()->subDays($days);
            }

            // Handle special keywords
            $specialDates = [
                'today' => now()->startOfDay(),
                'tomorrow' => now()->addDay()->startOfDay(),
                'yesterday' => now()->subDay()->startOfDay(),
                'now' => now(),
            ];

            if (isset($specialDates[strtolower($date)])) {
                return $specialDates[strtolower($date)];
            }

            return \Carbon\Carbon::parse($date);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Apply custom message from matching rule metadata
     */
    private function applyCustomMessage(NotificationDTO $notification): NotificationDTO
    {
        $rules = ! empty($notification->rules) ? $notification->rules : NotificationRule::where('channel', $notification->channel)
            ->where('is_active', true)
            ->orderBy('priority', 'asc')
            ->get();

        foreach ($rules as $rule) {
            // Check if this rule would apply to the notification
            if ($this->wouldRuleApply($rule, $notification)) {
                $ruleMetadata = is_array($rule->metadata) ? $rule->metadata : json_decode($rule->metadata, true) ?? [];

                // Check for custom message in rule metadata
                if (isset($ruleMetadata['custom_message']) && ! empty($ruleMetadata['custom_message'])) {
                    $customMessage = $this->processMessageTemplate($ruleMetadata['custom_message'], $notification, $ruleMetadata);

                    return new NotificationDTO(
                        id: $notification->id,
                        channel: $notification->channel,
                        recipient: $notification->recipient,
                        message: $customMessage,
                        metadata: array_merge($notification->metadata, ['applied_rule' => $rule->name]),
                        subject: $ruleMetadata['custom_subject'] ?? $notification->subject,
                        scheduledAt: $notification->scheduledAt,
                        priority: $notification->priority,
                        tags: array_merge($notification->tags, $ruleMetadata['additional_tags'] ?? []),
                        template: $notification->template,
                        templateData: array_merge($notification->templateData, $ruleMetadata['template_data'] ?? []),
                        rules: $notification->rules,
                    );
                }
            }
        }

        return $notification;
    }

    /**
     * Check if a rule would apply to a notification (without side effects)
     */
    private function wouldRuleApply(NotificationRule $rule, NotificationDTO $notification): bool
    {
        // Store current error state
        $originalError = $this->rulesError;

        // Test if rule would apply
        $result = $this->evaluateRule($rule, $notification);

        // Restore original error state
        $this->rulesError = $originalError;

        return $result;
    }

    /**
     * Process message template with notification data and rule metadata
     */
    private function processMessageTemplate(string $messageTemplate, NotificationDTO $notification, array $ruleMetadata = []): string
    {

        $subject = $notification->metadata['{custom_subject}'] ?? $notification->subject ?? '';
        $replacements = [
            '{recipient}' => $notification->recipient,
            '{original_message}' => $notification->message,
            '{priority}' => $notification->priority,
            '{subject}' => trim($subject),
            '{date}' => now()->format('Y-m-d'),
            '{time}' => now()->format('H:i:s'),
            '{datetime}' => now()->format('Y-m-d H:i:s'),
            '{notification_id}' => $notification->id,
        ];

        // Add metadata values
        foreach ($notification->metadata as $key => $value) {

            if ($value instanceof DateTimeInterface) {
                $replacements['{'.$key.'}'] = $value->format('d/m/Y');
            } else {
                $replacements['{'.$key.'}'] = is_string($value) ? $value : json_encode($value);
            }
        }

        // Add rule metadata values
        foreach ($ruleMetadata as $key => $value) {
            if ($key !== 'custom_message' && $key !== 'custom_subject') {
                $replacements['{rule_'.$key.'}'] = is_string($value) ? $value : json_encode($value);
            }
        }

        // Add tags
        if (! empty($notification->tags)) {
            $replacements['{tags}'] = implode(', ', $notification->tags);
        }

        return str_replace(array_keys($replacements), array_values($replacements), $messageTemplate);
    }
}
