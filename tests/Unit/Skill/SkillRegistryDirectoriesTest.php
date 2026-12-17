<?php

declare(strict_types=1);

namespace Odiseo\AiConversationalAgentBundle\Tests\Unit\Skill;

use Odiseo\AiConversationalAgentBundle\Skill\SkillLoadException;
use Odiseo\AiConversationalAgentBundle\Skill\SkillRegistry;
use PHPUnit\Framework\TestCase;

final class SkillRegistryDirectoriesTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/odiseo-skills-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*/*/SKILL.md') ?: [] as $file) {
            unlink($file);
            rmdir(\dirname($file));
        }
        foreach (glob($this->dir.'/*') ?: [] as $root) {
            rmdir($root);
        }
        if (is_dir($this->dir)) {
            rmdir($this->dir);
        }
    }

    public function testTheSkillsOfEveryRootAreRead(): void
    {
        $this->skill('base', 'search', 'Search.');
        $this->skill('extra', 'refunds', 'Refunds.');

        $registry = SkillRegistry::fromDirectories([$this->dir.'/base', $this->dir.'/extra']);

        self::assertSame(['refunds', 'search'], $registry->names());
    }

    public function testALaterRootReplacesASkillOfTheSameName(): void
    {
        $this->skill('base', 'care', 'Base flow.');
        $this->skill('extra', 'care', 'Extended flow.');

        $registry = SkillRegistry::fromDirectories([$this->dir.'/base', $this->dir.'/extra']);

        self::assertSame(['care'], $registry->names());
        self::assertStringContainsString('Extended flow.', (string) $registry->instructions('care'));
    }

    public function testNoRootsGiveAnEmptyRegistry(): void
    {
        self::assertSame([], SkillRegistry::fromDirectories([])->names());
    }

    public function testAMissingRootFails(): void
    {
        $this->expectException(SkillLoadException::class);

        SkillRegistry::fromDirectories([$this->dir.'/missing']);
    }

    private function skill(string $root, string $name, string $body): void
    {
        mkdir($this->dir.'/'.$root.'/'.$name, 0o777, true);
        file_put_contents($this->dir.'/'.$root.'/'.$name.'/SKILL.md', "---\nname: {$name}\ndescription: The {$name} flow.\n---\n{$body}\n");
    }
}
