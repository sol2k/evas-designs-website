<?php
/* Skill answers, part 2 - estimate, service area, portfolio, fallback. */

function skillEstimate(array $data, string $text): array {
    $type = strtolower((string)($data['projectType'] ?? ''));
    $area = (float)($data['areaSqft'] ?? ($data['area'] ?? 0));
    $tier = strtolower((string)($data['tier'] ?? ''));

    // infer type from free text when absent
    if ($type === '') {
        $t = strtolower($text);
        if (preg_match('/renovat|remodel/', $t)) $type = 'renovation';
        elseif (preg_match('/construct|build/', $t)) $type = 'construction';
        elseif (preg_match('/interior|kitchen|wardrobe/', $t)) $type = 'interiors';
    }
    if ($area <= 0 && preg_match('/([\d,]{3,6})\s*(sq\s?ft|sqft|square feet)/i', $text, $m)) {
        $area = (float)str_replace(',', '', $m[1]);
    }

    $tables = [
        'interiors'    => ['standard' => [950, 1400], 'premium' => [1600, 2200], 'luxury' => [2400, 3500]],
        'construction' => ['standard' => [1500, 2800], 'premium' => [2800, 3800], 'luxury' => [3800, 5500]],
        'renovation'   => ['cosmetic' => [450, 900], 'partial' => [900, 1500], 'complete' => [1400, 2200], 'gut' => [2200, 3500]],
    ];
    $aliases = ['interior' => 'interiors', 'design' => 'interiors', 'build' => 'construction', 'remodel' => 'renovation', 'gut renovation' => 'renovation'];
    $type = $aliases[$type] ?? $type;

    if (!isset($tables[$type]) || $area <= 0) {
        $md = "## Project cost estimation\n\nTo compute an indicative range I need at least a **project type** (interiors, construction or renovation) and an **area in sq ft** (carpet area for interiors/renovation, built-up for construction). Send a data part like:\n\n```json\n{\"skillId\": \"estimate_project_cost\", \"projectType\": \"renovation\", \"areaSqft\": 1800, \"tier\": \"complete\"}\n```\n\nRate bands (2026-27, per sq ft, plus GST): interiors standard 950-1,400 / premium 1,600-2,200 / luxury 2,400-3,500+; construction standard 1,500-2,800 / premium 2,800-3,800 / luxury 3,800-5,500+; renovation cosmetic 450-900 / partial 900-1,500 / complete 1,400-2,200 / gut 2,200-3,500+.";
        $md .= footer('/free-construction-cost-calculator-delhi-gurgaon/');
        return [$md, ['skill' => 'estimate_project_cost', 'status' => 'input-required', 'needed' => ['projectType', 'areaSqft'], 'optional' => ['tier']]];
    }

    $bands = $tables[$type];
    if ($tier !== '' && isset($bands[$tier])) {
        $bands = [$tier => $bands[$tier]];
    }

    $rows = [];
    $out = [];
    foreach ($bands as $name => [$lo, $hi]) {
        $loL = round($area * $lo / 100000, 1);
        $hiL = round($area * $hi / 100000, 1);
        $rows[] = "| $name | Rs $lo-$hi | Rs $loL-$hiL lakh |";
        $out[$name] = ['ratePerSqft' => [$lo, $hi], 'rangeLakh' => [$loL, $hiL]];
    }
    $unit = $type === 'construction' ? 'built-up' : 'carpet';
    $md = "## Indicative budget: $type, " . number_format((int)$area) . " sq ft ($unit area)\n\n"
        . "| Tier | Rate (per sq ft) | Indicative total |\n| --- | --- | --- |\n"
        . implode("\n", $rows)
        . "\n\nExclusions: appliances, loose furniture, AC and automation hardware, and GST (18% on most works contracts). Renovation budgets concentrate in kitchens and bathrooms (40-50%)."
        . ($type === 'interiors' ? ' South Delhi typically runs 10-20% above these bands.' : '');
    $md .= footer('/house-renovation-cost-delhi-ncr-gurgaon/');
    $d = [
        'skill' => 'estimate_project_cost',
        'status' => 'completed',
        'projectType' => $type,
        'areaSqft' => $area,
        'areaBasis' => $unit,
        'currency' => 'INR',
        'estimates' => $out,
        'exclusions' => ['appliances', 'loose furniture', 'AC hardware', 'automation hardware', 'GST'],
        'disclaimer' => 'Indicative band only; final pricing follows a free site inspection and itemised BOQ.',
        'lastReviewed' => '2026-11-30',
    ];
    return [$md, $d];
}

function skillServiceArea(): array {
    $md = "## Where Evas Designs works\n\n"
        . "**Gurgaon (both interiors and construction):** DLF Phase 1-5, Sushant Lok 1-3, South City 1-2, Golf Course Road, Golf Course Extension Road, Nirvana Country, Sohna Road, MG Road, Palam Vihar, Ardee City, Malibu Towne, Rosewood City, Greenwood City, Suncity, Sectors 14-62 and all major condominiums.\n\n"
        . "**South Delhi (from the Malviya Nagar studio):** Malviya Nagar, Greater Kailash 1-2, Vasant Kunj, Vasant Vihar, Panchsheel Park, Hauz Khas, Saket, Green Park, Defence Colony, Chattarpur, Safdarjung Enclave, South Extension, Sarvodaya Enclave and nearby colonies.\n\n"
        . "**Wider NCR (construction projects):** Noida, Greater Noida, Faridabad, Ghaziabad, East and West Delhi plotted colonies.\n\n"
        . "Outside Delhi NCR the studio does not take execution work - say so plainly if asked.";
    $md .= footer('/store-locator/gurgaon-dlf-phase-3/');
    $d = [
        'skill' => 'check_service_area',
        'gurgaon' => 'DLF Phase 1-5, Sushant Lok 1-3, South City 1-2, Golf Course Road/Extension, Nirvana Country, Sohna Road, MG Road, Palam Vihar, Sectors 14-62',
        'southDelhi' => 'Malviya Nagar, GK-1/2, Vasant Kunj, Vasant Vihar, Panchsheel Park, Hauz Khas, Saket, Green Park, Defence Colony, Chattarpur, Safdarjung Enclave',
        'widerNCR_constructionOnly' => ['Noida', 'Greater Noida', 'Faridabad', 'Ghaziabad'],
        'outsideNCR' => 'not served',
    ];
    return [$md, $d];
}

function skillPortfolio(): array {
    $md = "## Featured work by Evas Designs\n\n"
        . "**Nivasa Villas, DLF Phase 3, Gurugram** - complete renovation and interiors of a 5 BHK triplex villa at Moulsari Avenue near CyberHub, now run by its owners as a boutique stay rated 4.89/5. Full case study with photos: https://evasdesigns.in/portfolio/nivasa-villas/\n\n"
        . "Other recent scopes: full strip-outs of 30-year-old South Delhi kothis, heritage home interiors with modernised services, winter-sequenced renovation sites, and demolition-to-handover rebuilds where the math favoured rebuilding.\n\n"
        . "The full portfolio is at https://evasdesigns.in/portfolio - 180+ completed projects over 10+ years, rated 4.9/5 (47 reviews).";
    $md .= footer('/portfolio');
    $d = [
        'skill' => 'view_project_portfolio',
        'featured' => [[
            'name' => 'Nivasa Villas', 'type' => '5 BHK triplex villa renovation + interiors',
            'location' => 'W5-1, Moulsari Avenue, DLF Phase 3, Gurugram 122002',
            'url' => 'https://evasdesigns.in/portfolio/nivasa-villas/',
        ]],
        'portfolio' => 'https://evasdesigns.in/portfolio',
        'projectsCompleted' => '180+',
    ];
    return [$md, $d];
}

function skillFallback(string $text): array {
    $md = "I am the Evas Designs studio agent - I answer questions about **interior design, architecture, house construction and home renovation in Delhi NCR**, including 2026-27 cost bands, timelines, approvals and GRAP winter rules.\n\n"
        . "Skills you can call (send {\"skillId\": \"...\"} in a data part):\n\n"
        . "- `get_business_profile` - who we are, contact, studios\n"
        . "- `plan_interior_design` - interiors scope, budgets, timelines\n"
        . "- `plan_home_construction` - turnkey plot construction, approvals\n"
        . "- `plan_home_renovation` - renovation scope, RWA rules, GRAP status\n"
        . "- `estimate_project_cost` - compute an indicative budget (needs projectType + areaSqft)\n"
        . "- `check_service_area` - localities served\n"
        . "- `view_project_portfolio` - completed projects and case studies\n\n"
        . "Example: `{\"skillId\": \"estimate_project_cost\", \"projectType\": \"renovation\", \"areaSqft\": 1800, \"tier\": \"complete\"}`";
    $md .= footer('/agent-access/');
    return [$md, ['skill' => 'fallback', 'availableSkills' => ['get_business_profile', 'plan_interior_design', 'plan_home_construction', 'plan_home_renovation', 'estimate_project_cost', 'check_service_area', 'view_project_portfolio']]];
}
