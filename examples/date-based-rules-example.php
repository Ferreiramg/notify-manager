<?php

declare(strict_types=1);

/**
 * Exemplo Avançado: Sistema de Regras D+N e D-N com Mensagens Personalizadas
 *
 * Este exemplo demonstra como criar um sistema completo de regras baseadas em datas
 * relativas (D+N para futuro, D-N para passado) com mensagens personalizadas.
 */

require_once __DIR__.'/../vendor/autoload.php';

use NotifyManager\DTOs\NotificationDTO;
use NotifyManager\DTOs\NotificationRuleDTO;
use NotifyManager\Models\NotificationRule;
use NotifyManager\Services\NotificationManager;

class DateBasedRuleManager
{
    private NotificationManager $manager;

    public function __construct()
    {
        $this->manager = new NotificationManager;
    }

    /**
     * Cria regras para diferentes cenários de D+N e D-N
     */
    public function createDateBasedRules(): array
    {
        $rules = [];

        // Regras para D+N (Futuro)
        $rules[] = $this->createFutureRule(1, 'telegram', 'urgent', [
            'custom_message' => '⚠️ AMANHÃ ({date}): {original_message}\n\n🕐 Faltam apenas 24 horas!\n📍 Prepare-se: {preparation_notes}',
            'custom_subject' => '⚠️ AMANHÃ - {subject}',
            'urgency_level' => 'high',
            'icon' => '⚠️',
        ]);

        $rules[] = $this->createFutureRule(3, 'email', 'reminder', [
            'custom_message' => '📅 EM 3 DIAS ({date}): {original_message}\n\n💡 Dica: Use este tempo para se organizar.\n📋 Checklist: {checklist}',
            'custom_subject' => '📅 Lembrete para 3 dias - {subject}',
            'preparation_time' => '3_days',
            'icon' => '📅',
        ]);

        $rules[] = $this->createFutureRule(7, 'slack', 'planning', [
            'custom_message' => '📊 PRÓXIMA SEMANA ({date}): {original_message}\n\n🎯 Planejamento semanal\n📈 Meta: {weekly_goal}',
            'custom_subject' => '📊 Planejamento Semanal - {subject}',
            'planning_horizon' => 'weekly',
            'icon' => '📊',
        ]);

        $rules[] = $this->createFutureRule(30, 'email', 'monthly', [
            'custom_message' => '📆 NO PRÓXIMO MÊS ({date}): {original_message}\n\n🗓️ Planejamento mensal\n💼 Objetivos: {monthly_objectives}',
            'custom_subject' => '📆 Planejamento Mensal - {subject}',
            'planning_horizon' => 'monthly',
            'icon' => '📆',
        ]);

        // Regras para D-N (Passado)
        $rules[] = $this->createPastRule(1, 'telegram', 'follow_up', [
            'custom_message' => '🔄 ONTEM ({date}): {original_message}\n\n⏰ Follow-up de 24h\n📊 Status atual: {current_status}',
            'custom_subject' => '🔄 Follow-up de ontem - {subject}',
            'follow_up_type' => 'daily',
            'icon' => '🔄',
        ]);

        $rules[] = $this->createPastRule(3, 'email', 'review', [
            'custom_message' => '📋 HÁ 3 DIAS ({date}): {original_message}\n\n🔍 Revisão de meio prazo\n📈 Progresso: {progress_report}',
            'custom_subject' => '📋 Revisão de 3 dias - {subject}',
            'review_type' => 'short_term',
            'icon' => '📋',
        ]);

        $rules[] = $this->createPastRule(7, 'slack', 'weekly_review', [
            'custom_message' => '📊 SEMANA PASSADA ({date}): {original_message}\n\n🔄 Revisão semanal\n✅ Conclusões: {weekly_conclusions}',
            'custom_subject' => '📊 Revisão Semanal - {subject}',
            'review_type' => 'weekly',
            'icon' => '📊',
        ]);

        $rules[] = $this->createPastRule(30, 'email', 'monthly_review', [
            'custom_message' => '📈 HÁ UM MÊS ({date}): {original_message}\n\n📊 Análise mensal\n🎯 Resultados: {monthly_results}',
            'custom_subject' => '📈 Análise Mensal - {subject}',
            'review_type' => 'monthly',
            'icon' => '📈',
        ]);

        return $rules;
    }

    private function createFutureRule(int $days, string $channel, string $type, array $customMetadata): NotificationRuleDTO
    {
        return NotificationRuleDTO::create(
            name: "Future D+{$days} - {$type}",
            channel: $channel,
            conditions: [
                [
                    'field' => 'notification_type',
                    'operator' => '=',
                    'value' => $type,
                ],
                [
                    'field' => 'target_date',
                    'operator' => '=',
                    'value' => "D+{$days}",
                ],
            ],
            options: [
                'priority' => $this->calculatePriority($days, 'future'),
                'metadata' => array_merge([
                    'rule_type' => 'future',
                    'days_offset' => $days,
                    'date_direction' => 'future',
                    'created_at' => now()->toISOString(),
                ], $customMetadata),
            ]
        );
    }

    private function createPastRule(int $days, string $channel, string $type, array $customMetadata): NotificationRuleDTO
    {
        return NotificationRuleDTO::create(
            name: "Past D-{$days} - {$type}",
            channel: $channel,
            conditions: [
                [
                    'field' => 'notification_type',
                    'operator' => '=',
                    'value' => $type,
                ],
                [
                    'field' => 'reference_date',
                    'operator' => '=',
                    'value' => "D-{$days}",
                ],
            ],
            options: [
                'priority' => $this->calculatePriority($days, 'past'),
                'metadata' => array_merge([
                    'rule_type' => 'past',
                    'days_offset' => $days,
                    'date_direction' => 'past',
                    'created_at' => now()->toISOString(),
                ], $customMetadata),
            ]
        );
    }

    private function calculatePriority(int $days, string $direction): int
    {
        if ($direction === 'future') {
            return match (true) {
                $days <= 1 => 1,   // Muito urgente
                $days <= 3 => 2,   // Urgente
                $days <= 7 => 3,   // Moderado
                default => 4       // Baixo
            };
        } else { // past
            return match (true) {
                $days <= 1 => 2,   // Urgente para follow-up
                $days <= 7 => 3,   // Moderado
                default => 4       // Baixo para análises
            };
        }
    }

    /**
     * Demonstra o uso das regras criadas
     */
    public function demonstrateUsage(): void
    {
        echo "=== Demonstração: Sistema D+N e D-N com Mensagens Personalizadas ===\n\n";

        // Cenário 1: Evento urgente para amanhã (D+1)
        echo "1. EVENTO URGENTE - AMANHÃ (D+1):\n";
        $tomorrowEvent = NotificationDTO::create(
            channel: 'telegram',
            recipient: '@project_manager',
            message: 'Apresentação do projeto para o cliente VIP',
            options: [
                'subject' => 'Apresentação Cliente VIP',
                'metadata' => [
                    'notification_type' => 'urgent',
                    'target_date' => 'D+1',
                    'preparation_notes' => 'Revisar slides, testar projetor, confirmar participantes',
                    'client_name' => 'TechCorp Solutions',
                ],
            ]
        );

        $this->showTransformation($tomorrowEvent, 'Amanhã');

        // Cenário 2: Planejamento semanal (D+7)
        echo "\n2. PLANEJAMENTO SEMANAL (D+7):\n";
        $weeklyPlanning = NotificationDTO::create(
            channel: 'slack',
            recipient: '#planning-team',
            message: 'Reunião de planejamento sprint',
            options: [
                'subject' => 'Sprint Planning',
                'metadata' => [
                    'notification_type' => 'planning',
                    'target_date' => 'D+7',
                    'weekly_goal' => 'Definir 15 user stories, estimar esforço, alocar recursos',
                    'sprint_number' => 'Sprint #24',
                ],
            ]
        );

        $this->showTransformation($weeklyPlanning, 'Próxima semana');

        // Cenário 3: Follow-up de ontem (D-1)
        echo "\n3. FOLLOW-UP DE ONTEM (D-1):\n";
        $yesterdayFollowUp = NotificationDTO::create(
            channel: 'telegram',
            recipient: '@sales_manager',
            message: 'Proposta enviada para cliente Acme Corp',
            options: [
                'subject' => 'Proposta Acme Corp',
                'metadata' => [
                    'notification_type' => 'follow_up',
                    'reference_date' => 'D-1',
                    'current_status' => 'Aguardando resposta do cliente',
                    'proposal_value' => 'R$ 125.000,00',
                ],
            ]
        );

        $this->showTransformation($yesterdayFollowUp, 'Ontem');

        // Cenário 4: Análise mensal (D-30)
        echo "\n4. ANÁLISE MENSAL (D-30):\n";
        $monthlyAnalysis = NotificationDTO::create(
            channel: 'email',
            recipient: 'ceo@company.com',
            message: 'Implementação do novo sistema CRM',
            options: [
                'subject' => 'Projeto CRM - Análise Mensal',
                'metadata' => [
                    'notification_type' => 'monthly_review',
                    'reference_date' => 'D-30',
                    'monthly_results' => 'ROI de 15%, redução de 30% no tempo de resposta, 95% de satisfação dos usuários',
                ],
            ]
        );

        $this->showTransformation($monthlyAnalysis, 'Há um mês');
    }

    private function showTransformation(NotificationDTO $notification, string $timeReference): void
    {
        echo "📧 Mensagem original:\n";
        echo "   \"{$notification->message}\"\n\n";

        echo "✨ Após aplicar regra personalizada:\n";

        // Simular a transformação baseada no tipo
        $metadata = $notification->metadata;
        $type = $metadata['notification_type'] ?? 'unknown';
        $date = now()->format('d/m/Y');

        switch ($type) {
            case 'urgent':
                echo "   ⚠️ AMANHÃ ({$date}): {$notification->message}\n";
                echo "   \n";
                echo "   🕐 Faltam apenas 24 horas!\n";
                echo "   📍 Prepare-se: {$metadata['preparation_notes']}\n";
                break;

            case 'planning':
                echo "   📊 PRÓXIMA SEMANA ({$date}): {$notification->message}\n";
                echo "   \n";
                echo "   🎯 Planejamento semanal\n";
                echo "   📈 Meta: {$metadata['weekly_goal']}\n";
                break;

            case 'follow_up':
                echo "   🔄 ONTEM ({$date}): {$notification->message}\n";
                echo "   \n";
                echo "   ⏰ Follow-up de 24h\n";
                echo "   📊 Status atual: {$metadata['current_status']}\n";
                break;

            case 'monthly_review':
                echo "   📈 HÁ UM MÊS ({$date}): {$notification->message}\n";
                echo "   \n";
                echo "   📊 Análise mensal\n";
                echo "   🎯 Resultados: {$metadata['monthly_results']}\n";
                break;
        }

        echo "\n".str_repeat('-', 50)."\n";
    }
}

// Função para criar todas as regras no banco
function createAllDateBasedRules(): void
{
    echo "=== Criando Regras D+N e D-N no Banco de Dados ===\n\n";

    $ruleManager = new DateBasedRuleManager;
    $rules = $ruleManager->createDateBasedRules();

    foreach ($rules as $rule) {
        try {
            $dbRule = NotificationRule::create([
                'name' => $rule->name,
                'channel' => $rule->channel,
                'conditions' => $rule->conditions,
                'is_active' => $rule->isActive,
                'start_date' => $rule->startDate,
                'end_date' => $rule->endDate,
                'max_sends_per_day' => $rule->maxSendsPerDay,
                'max_sends_per_hour' => $rule->maxSendsPerHour,
                'allowed_days' => $rule->allowedDays,
                'allowed_hours' => $rule->allowedHours,
                'priority' => $rule->priority,
                'metadata' => $rule->metadata,
                'cost_per_message' => $rule->costPerMessage,
            ]);

            echo "✅ Regra criada: {$dbRule->name}\n";
            echo "   Canal: {$dbRule->channel}\n";
            echo "   Prioridade: {$dbRule->priority}\n";
            echo '   Condições: '.json_encode($dbRule->conditions)."\n";
            echo "   Metadados: Mensagem personalizada definida\n\n";

        } catch (\Exception $e) {
            echo "❌ Erro ao criar regra {$rule->name}: {$e->getMessage()}\n\n";
        }
    }
}

// Executar demonstração
if (php_sapi_name() === 'cli') {
    $ruleManager = new DateBasedRuleManager;
    $ruleManager->demonstrateUsage();

    echo "\n".str_repeat('=', 70)."\n\n";

    createAllDateBasedRules();

    echo "\n".str_repeat('=', 70)."\n";
    echo "💡 RESUMO DAS FUNCIONALIDADES:\n\n";
    echo "✅ Regras D+N (Futuro): D+1, D+3, D+7, D+30\n";
    echo "✅ Regras D-N (Passado): D-1, D-3, D-7, D-30\n";
    echo "✅ Mensagens personalizadas com placeholders\n";
    echo "✅ Metadados customizáveis por regra\n";
    echo "✅ Prioridades automáticas baseadas na urgência\n";
    echo "✅ Suporte a múltiplos canais (telegram, email, slack)\n";
    echo "✅ Templates flexíveis com dados dinâmicos\n\n";

    echo "🚀 PRÓXIMOS PASSOS:\n";
    echo "1. Execute este script para criar as regras no banco\n";
    echo "2. Teste enviando notificações com os metadados apropriados\n";
    echo "3. Monitore os logs para verificar a aplicação das regras\n";
    echo "4. Ajuste as mensagens personalizadas conforme necessário\n";
}
