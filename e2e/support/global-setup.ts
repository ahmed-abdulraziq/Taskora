import { execFileSync } from 'node:child_process';
import { writeFileSync } from 'node:fs';
import { database, env, root } from './server';

/**
 * A fresh, empty database for every run.
 */
export default function globalSetup(): void {
    writeFileSync(database, '');
    execFileSync('php', ['artisan', 'migrate:fresh', '--force'], {
        cwd: root,
        env: { ...process.env, ...env },
        stdio: 'inherit',
    });
}
