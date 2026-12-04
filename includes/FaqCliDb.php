<?php declare(strict_types = 1);

/**
 * Helpers de conexão compartilhados pelos scripts CLI standalone do módulo
 * (scripts/faq_export.php, scripts/faq_maintenance.php) — ambos rodam fora de
 * qualquer bootstrap do Zabbix, então conectam direto no MariaDB via mysqli, lendo as
 * credenciais do próprio zabbix.conf.php do frontend. Sem namespace de propósito, pra
 * poder ser carregado com um simples require_once, sem depender de autoload nenhum.
 */

function faqCliLoadDbConfig(string $path): array {
    if (!is_file($path) || !is_readable($path)) {
        throw new RuntimeException("Arquivo de config não encontrado ou sem permissão de leitura: {$path}");
    }

    $load = static function () use ($path): array {
        include $path;
        return $DB ?? [];
    };

    $db = $load();

    if (!is_array($db) || empty($db['DATABASE'])) {
        throw new RuntimeException("Não foi possível ler \$DB de {$path} — formato inesperado.");
    }

    return $db;
}

function faqCliConnect(string $configPath): mysqli {
    $dbConfig = faqCliLoadDbConfig($configPath);

    $conn = @new mysqli(
        $dbConfig['SERVER'] ?: 'localhost',
        $dbConfig['USER'] ?? '',
        $dbConfig['PASSWORD'] ?? '',
        $dbConfig['DATABASE'],
        (int)($dbConfig['PORT'] ?? 0) ?: 3306
    );

    if ($conn->connect_error) {
        throw new RuntimeException('Falha ao conectar no banco: ' . $conn->connect_error);
    }

    $conn->set_charset('utf8mb4');

    return $conn;
}
