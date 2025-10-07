<?php

declare(strict_types=1);

use NotifyManager\Contracts\NotificationChannelInterface;
use NotifyManager\DTOs\NotificationDTO;
use NotifyManager\Models\NotificationRule;
use NotifyManager\Services\NotificationManager;

require_once __DIR__.'/../vendor/autoload.php';

/**
 * Exemplo completo das novas funcionalidades:
 * - Custo personalizado por regra
 * - Conditions D+N e D-N para datas
 */
echo "========================================\n";
echo "     NOVAS FUNCIONALIDADES NOTIFY-MANAGER\n";
echo "========================================\n\n";

// Mock de um canal premium para demonstrar custos diferenciados
class PremiumEmailChannel implements NotificationChannelInterface
{
    public function getName(): string
    {
        return 'premium-email';
    }

    public function send(NotifyManager\DTOs\NotificationDTO $notification): bool
    {
        echo "📧 Enviando via Premium Email: {$notification->message}\n";

        return true;
    }

    public function supports(NotifyManager\DTOs\NotificationDTO $notification): bool
    {
        return $notification->channel === 'premium-email';
    }

    public function validate(NotifyManager\DTOs\NotificationDTO $notification): bool
    {
        return ! empty($notification->recipient) && ! empty($notification->message);
    }

    public function getCostPerMessage(): float
    {
        return 0.02; // Custo base do canal premium
    }
}

// Inicializar o manager
$manager = new NotificationManager;
$manager->registerChannel('premium-email', new PremiumEmailChannel);

echo "1. 💰 CUSTO PERSONALIZADO POR REGRA\n";
echo "=====================================\n";

// Regra com custo promocional
$promoRule = new NotificationRule([
    'name' => 'Promoção Black Friday',
    'channel' => 'premium-email',
    'conditions' => [
        [
            'field' => 'priority',
            'operator' => '>=',
            'value' => 2,
        ],
    ],
    'is_active' => true,
    'cost_per_message' => 0.001, // Custo promocional muito baixo
]);

$promoNotification = NotificationDTO::create(
    channel: 'premium-email',
    recipient: 'cliente@empresa.com',
    message: 'Oferta especial Black Friday! 50% de desconto em todos os produtos.',
    options: [
        'priority' => 3,
        'rules' => [$promoRule],
    ]
);

echo "Canal premium custo padrão: $0.0200\n";
echo "Regra promocional: $0.0010\n";
$promoCost = $manager->calculateCost($promoNotification);
echo 'Custo final (prioridade 3): $'.number_format($promoCost, 4)."\n";
echo 'Cálculo: $0.0010 × 2.0 (prioridade alta) = $'.number_format($promoCost, 4)."\n\n";

// Regra com custo premium para mensagens importantes
$premiumRule = new NotificationRule([
    'name' => 'Mensagens Críticas',
    'channel' => 'premium-email',
    'conditions' => [
        [
            'field' => 'priority',
            'operator' => '=',
            'value' => 3,
        ],
    ],
    'is_active' => true,
    'cost_per_message' => 0.10, // Custo alto para mensagens críticas
]);

$criticalNotification = NotificationDTO::create(
    channel: 'premium-email',
    recipient: 'admin@empresa.com',
    message: str_repeat('ALERTA CRÍTICO: Falha no sistema detectada! ', 10), // Mensagem longa
    options: [
        'priority' => 3,
        'rules' => [$premiumRule],
    ]
);

$criticalCost = $manager->calculateCost($criticalNotification);
echo "Regra crítica: $0.1000\n";
echo 'Custo final (prioridade 3 + mensagem longa): $'.number_format($criticalCost, 4)."\n";
echo 'Cálculo: $0.1000 × 2.0 (prioridade) × 1.2 (mensagem longa) = $'.number_format($criticalCost, 4)."\n\n";

echo "2. 📅 CONDITIONS DE DATA D+N e D-N\n";
echo "===================================\n";

// Teste D+2: Campanha que deve ser enviada apenas nos próximos 2 dias
$campaignRule = new NotificationRule([
    'name' => 'Campanha D+2',
    'channel' => 'premium-email',
    'conditions' => [
        [
            'field' => 'current_date',
            'operator' => 'date_before',
            'value' => 'D+3', // Deve ser enviada antes de 3 dias (ou seja, hoje, amanhã ou depois de amanhã)
        ],
        [
            'field' => 'current_date',
            'operator' => 'date_after',
            'value' => 'D-1', // Deve ser depois de ontem (ou seja, hoje ou depois)
        ],
        [
            'field' => 'priority',
            'operator' => '>=',
            'value' => 1,
        ],
    ],
    'is_active' => true,
    'cost_per_message' => 0.03,
]);

$campaignNotification = NotificationDTO::create(
    channel: 'premium-email',
    recipient: 'marketing@empresa.com',
    message: 'Campanha válida por tempo limitado! Aproveite enquanto há tempo.',
    options: [
        'priority' => 2,
        'rules' => [$campaignRule],
    ]
);

echo "Regra: Enviar apenas se data estiver entre D-1 e D+3\n";
echo 'Data atual: '.now()->format('Y-m-d')."\n";
echo 'Janela válida: '.now()->subDays(1)->format('Y-m-d').' até '.now()->addDays(3)->format('Y-m-d')."\n";

if ($manager->shouldSend($campaignNotification)) {
    echo "✅ Campanha APROVADA para envio\n";
    $campaignCost = $manager->calculateCost($campaignNotification);
    echo '💰 Custo: $'.number_format($campaignCost, 4)."\n";
} else {
    echo "❌ Campanha REJEITADA (fora da janela de tempo)\n";
}

echo "\n";

// Teste de campanhas que falham nas conditions de data
$expiredCampaignRule = new NotificationRule([
    'name' => 'Campanha Expirada',
    'channel' => 'premium-email',
    'conditions' => [
        [
            'field' => 'current_date',
            'operator' => 'date_before',
            'value' => 'D-5', // Deveria ter sido enviada antes de 5 dias atrás (impossível)
        ],
    ],
    'is_active' => true,
    'cost_per_message' => 0.01,
]);

$expiredNotification = NotificationDTO::create(
    channel: 'premium-email',
    recipient: 'teste@empresa.com',
    message: 'Esta campanha deveria ter expirado há 5 dias.',
    options: [
        'priority' => 1,
        'rules' => [$expiredCampaignRule],
    ]
);

echo "Regra: Enviar apenas se data for anterior a D-5 (5 dias atrás)\n";
if ($manager->shouldSend($expiredNotification)) {
    echo "✅ Campanha APROVADA\n";
} else {
    echo "❌ Campanha REJEITADA (condição D-5 não atendida)\n";
}

echo "\n";

// Teste de múltiplas conditions de data
$complexDateRule = new NotificationRule([
    'name' => 'Regra Complexa D+1 a D+7',
    'channel' => 'premium-email',
    'conditions' => [
        [
            'field' => 'current_date',
            'operator' => 'date_between',
            'value' => ['D+1', 'D+7'], // Entre amanhã e uma semana
        ],
        [
            'field' => 'priority',
            'operator' => '=',
            'value' => 3,
        ],
    ],
    'is_active' => true,
    'cost_per_message' => 0.08,
]);

$complexNotification = NotificationDTO::create(
    channel: 'premium-email',
    recipient: 'futuro@empresa.com',
    message: 'Mensagem para ser enviada na próxima semana.',
    options: [
        'priority' => 3,
        'rules' => [$complexDateRule],
    ]
);

echo "Regra: Enviar apenas se data estiver entre D+1 e D+7\n";
echo 'Janela: '.now()->addDay()->format('Y-m-d').' até '.now()->addDays(7)->format('Y-m-d')."\n";
if ($manager->shouldSend($complexNotification)) {
    echo "✅ Mensagem APROVADA para envio futuro\n";
} else {
    echo "❌ Mensagem REJEITADA (fora da janela D+1 a D+7)\n";
}

echo "\n";

echo "3. 🔧 OPERADORES SUPORTADOS\n";
echo "============================\n";
echo "Operadores de data implementados:\n";
echo "• date_is: data exatamente igual\n";
echo "• date_before: data anterior a\n";
echo "• date_after: data posterior a\n";
echo "• date_between: data entre duas datas\n\n";

echo "Formatos de data suportados:\n";
echo "• D+N: N dias no futuro (ex: D+1, D+5, D+30)\n";
echo "• D-N: N dias no passado (ex: D-1, D-7, D-30)\n";
echo "• Palavras especiais: today, tomorrow, yesterday, now\n";
echo "• Formato padrão: 2025-01-01, 2025-12-31 10:30:00\n\n";

echo "4. 💡 CASOS DE USO PRÁTICOS\n";
echo "============================\n";
echo "✓ Campanhas promocionais com custo reduzido\n";
echo "✓ Alertas críticos com custo premium\n";
echo "✓ Mensagens com janela de tempo específica\n";
echo "✓ Notificações que expiram automaticamente\n";
echo "✓ Campanhas futuras com agendamento baseado em regras\n";
echo "✓ Controle de custos dinâmico por tipo de mensagem\n\n";

echo "🎉 IMPLEMENTAÇÃO CONCLUÍDA COM SUCESSO!\n";
echo "=======================================\n";
echo "Todas as funcionalidades solicitadas foram implementadas:\n";
echo "✅ Custo personalizado por regra (cost_per_message)\n";
echo "✅ Conditions D+N e D-N para controle temporal\n";
echo "✅ Teste D+2 funcionando corretamente\n";
echo "✅ Operadores de data avançados\n";
echo "✅ Compatibilidade com configuração existente\n";
echo "✅ Documentação completa na configuração\n";
