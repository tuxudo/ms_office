<?php

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(Ms_office_model::class, function (Faker\Generator $faker) {
    // Coherent version + generation pairs (Microsoft Mac version trains)
    $gens = [
        2011 => ['14.7.' . $faker->numberBetween(0, 7)],
        2016 => ['15.' . $faker->numberBetween(27, 41) . '.0', '16.16.' . $faker->numberBetween(0, 27)],
        2019 => ['16.' . $faker->numberBetween(17, 52) . '.' . $faker->numerify('######')],
        2021 => ['16.' . $faker->numberBetween(53, 88) . '.' . $faker->numerify('######')],
        2024 => ['16.' . $faker->numberBetween(89, 115) . '.' . $faker->numerify('######')],
    ];
    $generation = $faker->randomElement([2011, 2016, 2019, 2021, 2024]);
    $app_version = $faker->randomElement($gens[$generation]);

    $registered = [
        'Microsoft Excel' => [
            'application_id' => 'XCEL2019',
            'applicationpath' => '/Applications/Microsoft Excel.app',
            'versionondisk' => $app_version,
            'lastupdateseen' => (string) $faker->dateTimeBetween('-2 months')->format('U'),
        ],
        'Microsoft Word' => [
            'application_id' => 'MSWD2019',
            'applicationpath' => '/Applications/Microsoft Word.app',
            'versionondisk' => $app_version,
            'lastupdateseen' => (string) $faker->dateTimeBetween('-2 months')->format('U'),
        ],
        'Microsoft Outlook' => [
            'application_id' => 'OPIM2019',
            'applicationpath' => '/Applications/Microsoft Outlook.app',
            'versionondisk' => $app_version,
            'lastupdateseen' => (string) $faker->dateTimeBetween('-2 months')->format('U'),
        ],
    ];

    $vl_types = [
        '',
        'Office 2024 Volume License',
        'Office 2021 Volume License',
        'Office 2019 Volume License',
        'Office 2016 Volume License',
        'Office 2019 Home and Business License',
        'Office 2016 Home and Student License',
        'Office Home Consumer License',
        'Office 2011 Home License',
        'Office Home Perpetual License',
        'Office 2024/2021 Volume License (Stacked)',
        'Office 2021/2019 Volume License (Stacked)',
    ];

    return [
        'channelname' => $faker->randomElement(['Current', 'Preview', 'Beta']),
        'howtocheck' => $faker->randomElement(['AutomaticDownload', 'AutomaticCheck', 'Manual']),
        'lastcheckforupdates' => $faker->dateTimeBetween('-2 weeks')->format('U'),
        'manifestserver' => $faker->randomElement(['', 'officecdn.microsoft.com']),
        'o365_license_count' => $faker->numberBetween(0, 5),
        'o365_detected' => $faker->randomElement([0, 1]),
        'shared_o365_license' => $faker->randomElement([0, 1]),
        'enablecheckforupdatesbutton' => $faker->randomElement([0, 1]),
        'sendalltelemetryenabled' => $faker->randomElement([0, 1]),
        'disableinsidercheckbox' => $faker->randomElement([0, 1]),
        'startdaemononapplaunch' => $faker->randomElement([0, 1]),
        'updatecache' => $faker->randomElement(['', '/Library/Application Support/Microsoft/MAU2.0']),
        'vl_license_type' => $faker->randomElement($vl_types),
        'registeredapplications' => json_encode($registered),
        'mau_privilegedhelpertool' => $faker->randomElement([0, 1]),
        'autoupdate_app_version' => '4.' . $faker->numberBetween(60, 79) . '.0',
        'autoupdate_mas' => null,
        'excel_app_version' => $app_version,
        'excel_mas' => $faker->randomElement([0, 1]),
        'excel_office_generation' => $generation,
        'onedrive_app_version' => $faker->numerify('24.##.#'),
        'onedrive_mas' => $faker->randomElement([0, 1]),
        'onenote_app_version' => $app_version,
        'onenote_mas' => $faker->randomElement([0, 1]),
        'onenote_office_generation' => $generation,
        'outlook_app_version' => $app_version,
        'outlook_mas' => $faker->randomElement([0, 1]),
        'outlook_office_generation' => $generation,
        'powerpoint_app_version' => $app_version,
        'powerpoint_mas' => $faker->randomElement([0, 1]),
        'powerpoint_office_generation' => $generation,
        'remote_desktop_app_version' => $faker->numerify('11.##.#'),
        'remote_desktop_mas' => $faker->randomElement([0, 1]),
        'skype_for_business_app_version' => $faker->numerify('16.##.#'),
        'skype_for_business_mas' => $faker->randomElement([0, 1]),
        'word_app_version' => $app_version,
        'word_mas' => $faker->randomElement([0, 1]),
        'word_office_generation' => $generation,
        'suite_office_generation' => $generation,
        'teams_app_version' => $faker->numerify('1.##.#'),
        'teams_mas' => $faker->randomElement([0, 1]),
        'msupdate_check_enabled' => 0,
        'company_portal_app_version' => $faker->numerify('5.#.#'),
        'edge_app_version' => $faker->numerify('12#.#.#'),
        'atp_defender_app_version' => $faker->numerify('1##.#.#'),
        'yammer_app_version' => $faker->numerify('7.#.#'),
        'o365_user_accounts' => $faker->boolean(40)
            ? ($faker->userName() . ' - ' . $faker->safeEmail())
            : '',
        'copilot_app_version' => $faker->numerify('1.#.#'),
    ];
});
