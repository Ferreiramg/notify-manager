<?php

declare(strict_types=1);

/**
 * Exemplo de como usar mensagens personalizadas com metadados nas regras
 *
 * Este exemplo demonstra:
 * 1. Como criar regras com mensagens personalizadas nos metadados
 * 2. Como usar condições D+N e D-N com mensagens específicas
 * 3. Como usar templates nas mensagens personalizadas
 * 4. Como adicionar dados extras via metadados
 */

require_once __DIR__.'/../vendor/autoload.php';

use NotifyManager\DTOs\NotificationDTO;
use NotifyManager\DTOs\NotificationRuleDTO;
use NotifyManager\Models\NotificationRule;
use NotifyManager\Services\NotificationManager;

// Exemplo 1: Regra para notificações urgentes (D+0, hoje)
$urgentRule = NotificationRuleDTO::create(
    name: 'Urgent Notifications Today',
    channel: 'telegram',
    conditions: [
        [
            'field' => 'priority',
            'operator' => '>=',
            'value' => 3,
        ],
        [
            'field' => 'urgency_date',
            'operator' => '=',
            'value' => 'D+0', // Hoje
        ],
    ],
    options: [
        'priority' => 1,
        'metadata' => [
            'custom_message' => '🚨 URGENTE: {original_message}\n\n⏰ Data: {date}\n👤 Para: {recipient}\n📧 ID: {notification_id}',
            'custom_subject' => '🚨 ALERTA URGENTE - {subject}',
            'additional_tags' => ['urgent', 'today'],
            'template_data' => [
                'alert_icon' => '🚨',
                'priority_level' => 'ALTA',
            ],
        ],
    ]
);

// Exemplo 2: Regra para lembretes futuros (D+3, daqui a 3 dias)
$reminderRule = NotificationRuleDTO::create(
    name: 'Future Reminders D+3',
    channel: 'email',
    conditions: [
        [
            'field' => 'type',
            'operator' => '=',
            'value' => 'reminder',
        ],
        [
            'field' => 'reminder_date',
            'operator' => '=',
            'value' => 'D+3', // Daqui a 3 dias
        ],
    ],
    options: [
        'priority' => 2,
        'metadata' => [
            'custom_message' => '📅 Lembrete para {reminder_date}:\n\n{original_message}\n\n💡 Este lembrete foi configurado para {rule_days_ahead} dias no futuro.\n📧 Destinatário: {recipient}',
            'custom_subject' => '📅 Lembrete - {subject} (em 3 dias)',
            'additional_tags' => ['reminder', 'future', 'd+3'],
            'days_ahead' => 3,
            'reminder_type' => 'future_planning',
        ],
    ]
);

// Exemplo 3: Regra para follow-ups passados (D-7, há 7 dias)
$followUpRule = NotificationRuleDTO::create(
    name: 'Follow-up D-7',
    channel: 'slack',
    conditions: [
        [
            'field' => 'type',
            'operator' => '=',
            'value' => 'follow_up',
        ],
        [
            'field' => 'reference_date',
            'operator' => '=',
            'value' => 'D-7', // Há 7 dias
        ],
    ],
    options: [
        'priority' => 3,
        'metadata' => [
            'custom_message' => '🔄 Follow-up sobre evento de {reference_date}:\n\n{original_message}\n\n📊 Status: {status}\n⏱️ Tempo decorrido: 7 dias\n👤 Responsável: {recipient}',
            'custom_subject' => '🔄 Follow-up - {subject}',
            'additional_tags' => ['follow_up', 'past_event', 'd-7'],
            'follow_up_type' => 'weekly_review',
        ],
    ]
);

// Exemplo 4: Regra condicional com múltiplas condições e mensagem personalizada
$conditionalRule = NotificationRuleDTO::create(
    name: 'VIP Customer Special Treatment',
    channel: 'whatsapp',
    conditions: [
        [
            'field' => 'customer_type',
            'operator' => '=',
            'value' => 'VIP',
        ],
        [
            'field' => 'urgency_level',
            'operator' => '>=',
            'value' => 2,
        ],
    ],
    options: [
        'priority' => 1,
        'max_sends_per_day' => 5,
        'allowed_hours' => [8, 9, 10, 11, 14, 15, 16, 17], // Horário comercial
        'metadata' => [
            'custom_message' => '⭐ Olá {customer_name},\n\nEsta é uma mensagem prioritária para nossos clientes VIP:\n\n{original_message}\n\n🎯 Nível de urgência: {urgency_level}\n📞 Para suporte imediato, ligue: {vip_phone}\n\n✨ Obrigado por ser nosso cliente VIP!',
            'custom_subject' => '⭐ VIP - {subject}',
            'additional_tags' => ['vip', 'priority', 'special_treatment'],
            'vip_phone' => '+55 11 9999-8888',
            'greeting_style' => 'formal_vip',
        ],
    ]
);

// Função para demonstrar o uso
function demonstrateCustomMessages()
{
    $manager = new NotificationManager;

    echo "=== Demonstração de Mensagens Personalizadas com Metadados ===\n\n";

    // Exemplo 1: Notificação urgente para hoje
    echo "1. Notificação Urgente (D+0):\n";
    $urgentNotification = NotificationDTO::create(
        channel: 'telegram',
        recipient: '@john_doe',
        message: 'Sistema crítico apresentando falhas. Intervenção imediata necessária.',
        options: [
            'priority' => 3,
            'subject' => 'Falha Crítica do Sistema',
            'metadata' => [
                'urgency_date' => 'D+0',
                'system' => 'payment_gateway',
                'severity' => 'critical',
            ],
        ]
    );

    echo 'Mensagem original: '.$urgentNotification->message."\n";
    echo "Após aplicar regra personalizada:\n";
    // A mensagem seria transformada pelo sistema baseado na regra
    echo "🚨 URGENTE: Sistema crítico apresentando falhas. Intervenção imediata necessária.\n\n";
    echo '⏰ Data: '.date('Y-m-d')."\n";
    echo "👤 Para: @john_doe\n";
    echo '📧 ID: '.$urgentNotification->id."\n\n";

    // Exemplo 2: Lembrete futuro
    echo "2. Lembrete Futuro (D+3):\n";
    $reminderNotification = NotificationDTO::create(
        channel: 'email',
        recipient: 'manager@company.com',
        message: 'Reunião de planejamento trimestral.',
        options: [
            'subject' => 'Reunião Trimestral',
            'metadata' => [
                'type' => 'reminder',
                'reminder_date' => 'D+3',
                'meeting_room' => 'Sala A',
                'duration' => '2 horas',
            ],
        ]
    );

    echo 'Mensagem original: '.$reminderNotification->message."\n";
    echo "Após aplicar regra personalizada:\n";
    echo "📅 Lembrete para D+3:\n\n";
    echo "Reunião de planejamento trimestral.\n\n";
    echo "💡 Este lembrete foi configurado para 3 dias no futuro.\n";
    echo "📧 Destinatário: manager@company.com\n\n";

    // Exemplo 3: Follow-up
    echo "3. Follow-up (D-7):\n";
    $followUpNotification = NotificationDTO::create(
        channel: 'slack',
        recipient: '#project-team',
        message: 'Verificação do progresso do projeto Alpha.',
        options: [
            'subject' => 'Projeto Alpha - Verificação',
            'metadata' => [
                'type' => 'follow_up',
                'reference_date' => 'D-7',
                'status' => 'em_andamento',
                'project_id' => 'ALPHA-2024',
            ],
        ]
    );

    echo 'Mensagem original: '.$followUpNotification->message."\n";
    echo "Após aplicar regra personalizada:\n";
    echo "🔄 Follow-up sobre evento de D-7:\n\n";
    echo "Verificação do progresso do projeto Alpha.\n\n";
    echo "📊 Status: em_andamento\n";
    echo "⏱️ Tempo decorrido: 7 dias\n";
    echo "👤 Responsável: #project-team\n\n";

    // Exemplo 4: Cliente VIP
    echo "4. Cliente VIP:\n";
    $vipNotification = NotificationDTO::create(
        channel: 'whatsapp',
        recipient: '+5511999998888',
        message: 'Sua solicitação de suporte foi recebida e está sendo processada.',
        options: [
            'subject' => 'Solicitação de Suporte',
            'metadata' => [
                'customer_type' => 'VIP',
                'urgency_level' => 3,
                'customer_name' => 'Maria Silva',
                'ticket_id' => 'VIP-2024-001',
            ],
        ]
    );

    echo 'Mensagem original: '.$vipNotification->message."\n";
    echo "Após aplicar regra personalizada:\n";
    echo "⭐ Olá Maria Silva,\n\n";
    echo "Esta é uma mensagem prioritária para nossos clientes VIP:\n\n";
    echo "Sua solicitação de suporte foi recebida e está sendo processada.\n\n";
    echo "🎯 Nível de urgência: 3\n";
    echo "📞 Para suporte imediato, ligue: +55 11 9999-8888\n\n";
    echo "✨ Obrigado por ser nosso cliente VIP!\n\n";
}

// Função para criar regras no banco de dados
function createRulesInDatabase()
{
    echo "=== Criando Regras no Banco de Dados ===\n\n";

    $rules = [
        [
            'name' => 'Urgent D+0 Rule',
            'channel' => 'telegram',
            'conditions' => [
                ['field' => 'priority', 'operator' => '>=', 'value' => 3],
                ['field' => 'urgency_date', 'operator' => '=', 'value' => 'D+0'],
            ],
            'is_active' => true,
            'priority' => 1,
            'metadata' => [
                'custom_message' => '🚨 URGENTE: {original_message}\n\n⏰ Data: {date}\n👤 Para: {recipient}',
                'custom_subject' => '🚨 ALERTA URGENTE - {subject}',
                'notification_type' => 'urgent_today',
            ],
        ],
        [
            'name' => 'Reminder D+3 Rule',
            'channel' => 'email',
            'conditions' => [
                ['field' => 'type', 'operator' => '=', 'value' => 'reminder'],
                ['field' => 'reminder_date', 'operator' => '=', 'value' => 'D+3'],
            ],
            'is_active' => true,
            'priority' => 2,
            'metadata' => [
                'custom_message' => '📅 Lembrete para {reminder_date}: {original_message}',
                'custom_subject' => '📅 Lembrete - {subject}',
                'notification_type' => 'future_reminder',
            ],
        ],
        [
            'name' => 'Follow-up D-7 Rule',
            'channel' => 'slack',
            'conditions' => [
                ['field' => 'type', 'operator' => '=', 'value' => 'follow_up'],
                ['field' => 'reference_date', 'operator' => '=', 'value' => 'D-7'],
            ],
            'is_active' => true,
            'priority' => 3,
            'metadata' => [
                'custom_message' => '🔄 Follow-up: {original_message}\n⏱️ Referência: há 7 dias',
                'custom_subject' => '🔄 Follow-up - {subject}',
                'notification_type' => 'past_followup',
            ],
        ],
    ];

    foreach ($rules as $ruleData) {
        try {
            $rule = NotificationRule::create($ruleData);
            echo "✅ Regra criada: {$rule->name} (ID: {$rule->id})\n";
        } catch (\Exception $e) {
            echo "❌ Erro ao criar regra {$ruleData['name']}: {$e->getMessage()}\n";
        }
    }

    echo "\n";
}

// Executar demonstração
if (php_sapi_name() === 'cli') {
    demonstrateCustomMessages();
    echo "\n".str_repeat('=', 60)."\n\n";
    createRulesInDatabase();
}
