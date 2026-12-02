<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Workouts done together with a connection: one row per request, nullable sides so a deleted
 * workout or account leaves the mention on the other side.
 */
final class Version20261202092544 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create workout_partnership.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE workout_partnership (id UUID NOT NULL, requester_alias VARCHAR(20) NOT NULL, partner_alias VARCHAR(20) NOT NULL, status VARCHAR(20) NOT NULL, requested_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, responded_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, requester_id UUID DEFAULT NULL, requester_workout_id UUID DEFAULT NULL, partner_id UUID DEFAULT NULL, partner_workout_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_8B1898DFED442CF4 ON workout_partnership (requester_id)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_8B1898DF3BA88588 ON workout_partnership (requester_workout_id)');
        $this->addSql('CREATE INDEX IDX_8B1898DF9393F8FE ON workout_partnership (partner_id)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_8B1898DFBC3DCC2F ON workout_partnership (partner_workout_id)');
        $this->addSql('ALTER TABLE workout_partnership ADD CONSTRAINT FK_8B1898DFED442CF4 FOREIGN KEY (requester_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE workout_partnership ADD CONSTRAINT FK_8B1898DF3BA88588 FOREIGN KEY (requester_workout_id) REFERENCES workout (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE workout_partnership ADD CONSTRAINT FK_8B1898DF9393F8FE FOREIGN KEY (partner_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE workout_partnership ADD CONSTRAINT FK_8B1898DFBC3DCC2F FOREIGN KEY (partner_workout_id) REFERENCES workout (id) ON DELETE SET NULL NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE workout_partnership DROP CONSTRAINT FK_8B1898DFED442CF4');
        $this->addSql('ALTER TABLE workout_partnership DROP CONSTRAINT FK_8B1898DF3BA88588');
        $this->addSql('ALTER TABLE workout_partnership DROP CONSTRAINT FK_8B1898DF9393F8FE');
        $this->addSql('ALTER TABLE workout_partnership DROP CONSTRAINT FK_8B1898DFBC3DCC2F');
        $this->addSql('DROP TABLE workout_partnership');
    }
}
