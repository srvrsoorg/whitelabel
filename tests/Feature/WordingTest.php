<?php

namespace Tests\Feature;

use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** Words that were in the messages and must not come back. */
class WordingTest extends TestCase
{
    public function test_the_messages_are_clear(): void
    {
        $found = [];
        foreach (Finder::create()->files()->in(app_path())->name('*.php') as $file) {
            // What a person reads; not the comments and not the logs.
            preg_match_all('/["\'](?:message)["\']\s*=>\s*(["\'])(.+?)\1/', $file->getContents(), $messages);
            foreach ($messages[2] as $message) {
                if (preg_match('/really wrong|want wrong|successfully|cloud platform|contact (your|the) administrator|E-?mail id|temporary|retention/i', $message)) {
                    $found[] = $file->getRelativePathname().': '.$message;
                }
            }
        }
        $this->assertSame([], $found);
    }
}
