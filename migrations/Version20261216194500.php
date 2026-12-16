<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216194500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Dodaje indeksy dla dat treningów i pomiarów ciała (WYD-8).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE INDEX IDX_WORKOUT_DATE ON workout (date)');
        $this->addSql('CREATE INDEX IDX_MEASUREMENT_DATE ON measurement (date)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IDX_WORKOUT_DATE');
        $this->addSql('DROP INDEX IDX_MEASUREMENT_DATE');
    }
}
