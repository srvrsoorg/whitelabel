<?php

namespace App\Services\Cloud;

/** The Ubuntu versions a customer can choose, and what each cloud company calls them. */
class UbuntuImages
{
    /** Amazon Lightsail has no 26.04 (December 2026). null: Vultr's number is looked up by its name. */
    public const AT = [
        'lightsail' => ['22' => 'ubuntu_22_04', '24' => 'ubuntu_24_04'],
        'digitalocean' => ['22' => 'ubuntu-22-04-x64', '24' => 'ubuntu-24-04-x64', '26' => 'ubuntu-26-04-x64'],
        'vultr' => ['22' => 1743, '24' => 2284, '26' => null],
        'linode' => ['22' => 'linode/ubuntu22.04', '24' => 'linode/ubuntu24.04', '26' => 'linode/ubuntu26.04'],
        'hetzner' => ['22' => 'ubuntu-22.04', '24' => 'ubuntu-24.04', '26' => 'ubuntu-26.04'],
    ];

    /** @return list<string> such as "24" */
    public static function versions(string $company): array
    {
        return array_map(strval(...), array_keys(self::AT[$company] ?? []));
    }
}
