<?php

declare(strict_types=1);

function runAutomaticMaintenance(PDO $pdo, string $driver = 'mysql'): array
{
    $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Manila'));
    $today = $now->format('Y-m-d');
    $timestamp = $now->format('Y-m-d H:i:s');
    $attemptsCutoff = $now->modify('-7 days')->format('Y-m-d H:i:s');
    $logsCutoff = $now->modify('-365 days')->format('Y-m-d H:i:s');
    $removed = ['drafts' => 0, 'attempts' => 0, 'logs' => 0];
    $inTransaction = false;

    try {
        $pdo->beginTransaction();
        $inTransaction = true;

        if ($driver === 'mysql') {
            $guard = $pdo->prepare('INSERT INTO site_settings (setting_key, setting_value, updated_at)
                VALUES (\'maintenance_last_run\', \'1970-01-01\', :now)
                ON DUPLICATE KEY UPDATE setting_key = setting_key');
        } else {
            $guard = $pdo->prepare('INSERT INTO site_settings (setting_key, setting_value, updated_at)
                VALUES (\'maintenance_last_run\', \'1970-01-01\', :now)
                ON CONFLICT (setting_key) DO NOTHING');
        }
        $guard->execute(['now' => $timestamp]);

        $claim = $pdo->prepare("UPDATE site_settings SET setting_value = :today, updated_at = :now
            WHERE setting_key = 'maintenance_last_run' AND setting_value < :today");
        $claim->execute(['today' => $today, 'now' => $timestamp]);
        if ($claim->rowCount() === 0) {
            $pdo->commit();
            $inTransaction = false;
            return ['ran' => false, 'removed' => $removed];
        }

        $stmt = $pdo->prepare("DELETE FROM vote_drafts WHERE election_id IN (SELECT id FROM elections WHERE status IN ('closed', 'archived', 'ended'))");
        $stmt->execute();
        $removed['drafts'] = (int) $stmt->rowCount();

        $stmt = $pdo->prepare('DELETE FROM login_attempts WHERE attempted_at < :cutoff');
        $stmt->execute(['cutoff' => $attemptsCutoff]);
        $removed['attempts'] = (int) $stmt->rowCount();

        $stmt = $pdo->prepare('DELETE FROM activity_logs WHERE created_at < :cutoff');
        $stmt->execute(['cutoff' => $logsCutoff]);
        $removed['logs'] = (int) $stmt->rowCount();

        $total = array_sum($removed);
        if ($total > 0) {
            $audit = $pdo->prepare('INSERT INTO activity_logs (admin_username, action, created_at) VALUES (:username, :action, :created_at)');
            $audit->execute([
                'username' => 'system',
                'action' => sprintf(
                    'Automatic maintenance removed %d ended-election draft(s), %d expired login attempt(s), and %d old activity line(s).',
                    $removed['drafts'],
                    $removed['attempts'],
                    $removed['logs']
                ),
                'created_at' => $timestamp,
            ]);
        }

        $pdo->commit();
        $inTransaction = false;
        return ['ran' => true, 'removed' => $removed];
    } catch (Throwable $error) {
        if ($inTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw new RuntimeException('Automatic maintenance failed.', 0, $error);
    }
}
