<?php

namespace Tests\Feature\Ops;

use Tests\TestCase;

/** The agency lock's database user (49.2b): the app signs in as its own user, migrations as the owner. */
class DatabaseOwnerTest extends TestCase
{
    public function test_the_owner_connection_falls_back_to_the_app_user_until_there_is_one(): void
    {
        $owner = config('database.connections.owner');
        $this->assertSame('pgsql', $owner['driver']);
        $this->assertSame(config('database.connections.pgsql.database'), $owner['database']);
        $this->assertArrayNotHasKey('read', $owner, 'Migrations always write to the primary.');
    }

    public function test_deploys_migrate_as_the_owner_and_backups_sign_in_as_the_owner(): void
    {
        $this->assertStringContainsString('migrate --force --database=owner', (string) file_get_contents(base_path('deploy/docker/deploy.sh')));
        $this->assertStringContainsString('migrate --force --database=owner', (string) file_get_contents(base_path('deploy/cell/deploy-cell.sh')));
        $compose = (string) file_get_contents(base_path('deploy/docker/compose.yml'));
        $this->assertStringContainsString('POSTGRES_USER: ${DB_OWNER_USERNAME:-${DB_USERNAME}}', $compose);
        $script = (string) file_get_contents(base_path('deploy/docker/create-app-db-user.sh'));
        $this->assertStringContainsString('NOSUPERUSER NOBYPASSRLS', $script);
        $this->assertStringContainsString('ALTER DEFAULT PRIVILEGES FOR ROLE', $script);
        $this->assertStringNotContainsString('echo "$PASSWORD"', $script, 'The password is never printed.');
        $deploy = (string) file_get_contents(base_path('.github/workflows/deploy.yml'));
        $this->assertStringContainsString('deploy/docker/create-app-db-user.sh', $deploy);
        $this->assertStringContainsString('deploy/docker/go-live-reset.sh', $deploy);
    }
}
