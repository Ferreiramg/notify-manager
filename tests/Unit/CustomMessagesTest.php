<?php

declare(strict_types=1);

use NotifyManager\Channels\EmailChannel;
use NotifyManager\DTOs\NotificationDTO;
use NotifyManager\Models\NotificationRule;
use NotifyManager\Services\NotificationManager;

describe('Custom Messages with Metadata', function () {
    beforeEach(function () {
        $this->manager = new NotificationManager;
        $this->manager->registerChannel('email', new EmailChannel);
    });

    it('applies custom message from rule metadata', function () {
        // Create a rule with custom message
        $rule = NotificationRule::create([
            'name' => 'Test Custom Message Rule',
            'channel' => 'email',
            'conditions' => [
                ['field' => 'type', 'operator' => '=', 'value' => 'test'],
            ],
            'is_active' => true,
            'priority' => 1,
            'metadata' => [
                'custom_message' => 'Custom: {original_message} - Sent to {recipient} at {date}',
                'custom_subject' => 'Custom Subject - {subject}',
            ],
        ]);

        $notification = NotificationDTO::create(
            'email',
            'test@example.com',
            'Original test message',
            [
                'subject' => 'Test Subject',
                'metadata' => ['type' => 'test'],
            ]
        );

        // Use reflection to access private method for testing
        $reflection = new ReflectionClass($this->manager);
        $method = $reflection->getMethod('applyCustomMessage');
        $method->setAccessible(true);

        $customizedNotification = $method->invoke($this->manager, $notification);

        expect($customizedNotification->message)
            ->toContain('Custom: Original test message')
            ->toContain('Sent to test@example.com')
            ->toContain(date('Y-m-d'));

        expect($customizedNotification->metadata['applied_rule'])
            ->toBe('Test Custom Message Rule');
    });

    it('processes message templates with notification metadata', function () {
        $rule = NotificationRule::create([
            'name' => 'Metadata Template Rule',
            'channel' => 'email',
            'conditions' => [
                ['field' => 'customer_type', 'operator' => '=', 'value' => 'VIP'],
            ],
            'is_active' => true,
            'priority' => 1,
            'metadata' => [
                'custom_message' => 'Hello {customer_name}, your {service_type} request: {original_message}',
                'service_level' => 'premium',
            ],
        ]);

        $notification = NotificationDTO::create(
            'email',
            'vip@example.com',
            'Service upgrade requested',
            [
                'metadata' => [
                    'customer_type' => 'VIP',
                    'customer_name' => 'John Doe',
                    'service_type' => 'premium',
                ],
            ]
        );

        $reflection = new ReflectionClass($this->manager);
        $method = $reflection->getMethod('applyCustomMessage');
        $method->setAccessible(true);

        $customized = $method->invoke($this->manager, $notification);

        expect($customized->message)
            ->toBe('Hello John Doe, your premium request: Service upgrade requested');
    });

    it('uses rule metadata placeholders with rule_ prefix', function () {
        $rule = NotificationRule::create([
            'name' => 'Rule Metadata Template',
            'channel' => 'email',
            'conditions' => [
                ['field' => 'priority', 'operator' => '>=', 'value' => 2],
            ],
            'is_active' => true,
            'priority' => 1,
            'metadata' => [
                'custom_message' => 'Priority {priority}: {original_message} - Level: {rule_urgency_level}',
                'urgency_level' => 'HIGH',
            ],
        ]);

        $notification = NotificationDTO::create(
            'email',
            'user@example.com',
            'Important notification',
            [
                'priority' => 3,
            ]
        );

        $reflection = new ReflectionClass($this->manager);
        $method = $reflection->getMethod('applyCustomMessage');
        $method->setAccessible(true);

        $customized = $method->invoke($this->manager, $notification);

        expect($customized->message)
            ->toBe('Priority 3: Important notification - Level: HIGH');
    });

    it('applies first matching rule with custom message', function () {
        // Create two rules with different priorities
        $highPriorityRule = NotificationRule::create([
            'name' => 'High Priority Rule',
            'channel' => 'email',
            'conditions' => [
                ['field' => 'urgent', 'operator' => '=', 'value' => true],
            ],
            'is_active' => true,
            'priority' => 1,
            'metadata' => [
                'custom_message' => 'HIGH PRIORITY: {original_message}',
            ],
        ]);

        $lowPriorityRule = NotificationRule::create([
            'name' => 'Low Priority Rule',
            'channel' => 'email',
            'conditions' => [
                ['field' => 'urgent', 'operator' => '=', 'value' => true],
            ],
            'is_active' => true,
            'priority' => 2,
            'metadata' => [
                'custom_message' => 'Low priority: {original_message}',
            ],
        ]);

        $notification = NotificationDTO::create(
            'email',
            'user@example.com',
            'Test message',
            [
                'metadata' => ['urgent' => true],
            ]
        );

        $reflection = new ReflectionClass($this->manager);
        $method = $reflection->getMethod('applyCustomMessage');
        $method->setAccessible(true);

        $customized = $method->invoke($this->manager, $notification);

        // Should use high priority rule (priority 1)
        expect($customized->message)->toBe('HIGH PRIORITY: Test message');
        expect($customized->metadata['applied_rule'])->toBe('High Priority Rule');
    });

    it('skips rules without custom_message in metadata', function () {
        $ruleWithoutCustomMessage = NotificationRule::create([
            'name' => 'No Custom Message Rule',
            'channel' => 'email',
            'conditions' => [
                ['field' => 'type', 'operator' => '=', 'value' => 'normal'],
            ],
            'is_active' => true,
            'priority' => 1,
            'metadata' => [
                'some_other_field' => 'value',
            ],
        ]);

        $ruleWithCustomMessage = NotificationRule::create([
            'name' => 'With Custom Message Rule',
            'channel' => 'email',
            'conditions' => [
                ['field' => 'type', 'operator' => '=', 'value' => 'normal'],
            ],
            'is_active' => true,
            'priority' => 2,
            'metadata' => [
                'custom_message' => 'Custom: {original_message}',
            ],
        ]);

        $notification = NotificationDTO::create(
            'email',
            'user@example.com',
            'Test message',
            [
                'metadata' => ['type' => 'normal'],
            ]
        );

        $reflection = new ReflectionClass($this->manager);
        $method = $reflection->getMethod('applyCustomMessage');
        $method->setAccessible(true);

        $customized = $method->invoke($this->manager, $notification);

        // Should use the rule with custom message (priority 2)
        expect($customized->message)->toBe('Custom: Test message');
        expect($customized->metadata['applied_rule'])->toBe('With Custom Message Rule');
    });

    it('returns original notification when no matching rules', function () {
        $rule = NotificationRule::create([
            'name' => 'Non-matching Rule',
            'channel' => 'email',
            'conditions' => [
                ['field' => 'type', 'operator' => '=', 'value' => 'different'],
            ],
            'is_active' => true,
            'priority' => 1,
            'metadata' => [
                'custom_message' => 'This should not be applied',
            ],
        ]);

        $notification = NotificationDTO::create(
            'email',
            'user@example.com',
            'Original message',
            [
                'metadata' => ['type' => 'normal'],
            ]
        );

        $reflection = new ReflectionClass($this->manager);
        $method = $reflection->getMethod('applyCustomMessage');
        $method->setAccessible(true);

        $customized = $method->invoke($this->manager, $notification);

        expect($customized->message)->toBe('Original message');
        expect($customized->metadata)->not->toHaveKey('applied_rule');
    });

    it('processes date-based placeholders correctly', function () {
        $rule = NotificationRule::create([
            'name' => 'Date Placeholder Rule',
            'channel' => 'email',
            'conditions' => [
                ['field' => 'date_test', 'operator' => '=', 'value' => true],
            ],
            'is_active' => true,
            'priority' => 1,
            'metadata' => [
                'custom_message' => 'Date: {date}, Time: {time}, DateTime: {datetime}',
            ],
        ]);

        $notification = NotificationDTO::create(
            'email',
            'user@example.com',
            'Test message',
            [
                'metadata' => ['date_test' => true],
            ]
        );

        $reflection = new ReflectionClass($this->manager);
        $method = $reflection->getMethod('applyCustomMessage');
        $method->setAccessible(true);

        $customized = $method->invoke($this->manager, $notification);

        $today = date('Y-m-d');
        $currentTime = date('H:i:s');

        expect($customized->message)
            ->toContain("Date: {$today}")
            ->toContain('Time: ')
            ->toContain('DateTime: ');
    });

    it('adds additional tags from rule metadata', function () {
        $rule = NotificationRule::create([
            'name' => 'Tags Rule',
            'channel' => 'email',
            'conditions' => [
                ['field' => 'add_tags', 'operator' => '=', 'value' => true],
            ],
            'is_active' => true,
            'priority' => 1,
            'metadata' => [
                'custom_message' => 'Tagged message: {original_message}',
                'additional_tags' => ['custom', 'automated', 'special'],
            ],
        ]);

        $notification = NotificationDTO::create(
            'email',
            'user@example.com',
            'Test message',
            [
                'tags' => ['original', 'test'],
                'metadata' => ['add_tags' => true],
            ]
        );

        $reflection = new ReflectionClass($this->manager);
        $method = $reflection->getMethod('applyCustomMessage');
        $method->setAccessible(true);

        $customized = $method->invoke($this->manager, $notification);

        expect($customized->tags)
            ->toContain('original')
            ->toContain('test')
            ->toContain('custom')
            ->toContain('automated')
            ->toContain('special');
    });

    it('handles D+N and D-N date conditions with custom messages', function () {
        // Rule for D+3 (future)
        $futureRule = NotificationRule::create([
            'name' => 'Future D+3 Rule',
            'channel' => 'email',
            'conditions' => [
                ['field' => 'target_date', 'operator' => '=', 'value' => 'D+3'],
            ],
            'is_active' => true,
            'priority' => 1,
            'metadata' => [
                'custom_message' => '📅 IN 3 DAYS: {original_message} (Reminder for {recipient})',
                'reminder_type' => 'future',
            ],
        ]);

        // Rule for D-7 (past)
        $pastRule = NotificationRule::create([
            'name' => 'Past D-7 Rule',
            'channel' => 'email',
            'conditions' => [
                ['field' => 'reference_date', 'operator' => '=', 'value' => 'D-7'],
            ],
            'is_active' => true,
            'priority' => 1,
            'metadata' => [
                'custom_message' => '🔄 7 DAYS AGO: {original_message} (Follow-up for {recipient})',
                'follow_up_type' => 'weekly',
            ],
        ]);

        // Test future notification
        $futureNotification = NotificationDTO::create(
            'email',
            'future@example.com',
            'Meeting with client',
            [
                'metadata' => ['target_date' => 'D+3'],
            ]
        );

        // Test past notification
        $pastNotification = NotificationDTO::create(
            'email',
            'past@example.com',
            'Project completed',
            [
                'metadata' => ['reference_date' => 'D-7'],
            ]
        );

        $reflection = new ReflectionClass($this->manager);
        $method = $reflection->getMethod('applyCustomMessage');
        $method->setAccessible(true);

        $customizedFuture = $method->invoke($this->manager, $futureNotification);
        $customizedPast = $method->invoke($this->manager, $pastNotification);

        expect($customizedFuture->message)
            ->toBe('📅 IN 3 DAYS: Meeting with client (Reminder for future@example.com)');

        expect($customizedPast->message)
            ->toBe('🔄 7 DAYS AGO: Project completed (Follow-up for past@example.com)');
    });
});
