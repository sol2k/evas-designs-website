<?php
/* Skill answers - included by index.php. Each returns [markdown, data]. */

function skillBusiness(): array {
    $md = "**Evas Designs** is a luxury design-build studio in Gurugram and South Delhi, India. One in-house team handles architecture, interior design, construction and home renovation under a single contract, from first sketch to final handover.\n\n"
        . "- **Experience:** 10+ years, 180+ completed projects, rated 4.9/5 (47 reviews)\n"
        . "- **Services:** interior design, residential architecture, turnkey house construction, complete home renovation\n"
        . "- **Service area:** all of Gurgaon, South Delhi, and the wider Delhi NCR for construction (Noida, Greater Noida, Faridabad, Ghaziabad)\n"
        . "- **Studio 1:** W5/3, DLF Phase 3, Gurugram 122010\n"
        . "- **Studio 2:** C-71, Shivalik Colony, Malviya Nagar, New Delhi 110017\n"
        . "- **Phone:** +91 99991 45949 | **WhatsApp:** +91 84475 12475 (Mon-Sat, 10:00-19:00 IST)\n"
        . "- **Website:** https://evasdesigns.in/ | Portfolio: https://evasdesigns.in/portfolio";
    $md .= footer('/about');
    $d = [
        'name' => 'Evas Designs', 'type' => 'Design-build studio',
        'services' => ['interior design', 'architecture', 'house construction', 'home renovation'],
        'experienceYears' => '10+', 'projectsCompleted' => '180+', 'rating' => '4.9/5 (47 reviews)',
        'phone' => '+91 99991 45949', 'whatsapp' => '+91 84475 12475', 'hours' => 'Mon-Sat 10:00-19:00 IST',
        'studios' => [
            'W5/3, DLF Phase 3, Gurugram 122010',
            'C-71, Shivalik Colony, Malviya Nagar, New Delhi 110017',
        ],
        'serviceArea' => ['Gurgaon', 'South Delhi', 'Delhi NCR (construction)'],
    ];
    return [$md, $d];
}

function skillInteriors(): array {
    $md = "## Interior design with Evas Designs\n\n"
        . "Full-home interiors for apartments, builder floors, bungalows and villas, plus modular kitchens, wardrobes, false ceilings, lighting and decor - designed in-house and executed by the studio's own teams. Office, retail, restaurant and cafe interiors too.\n\n"
        . "**2026-27 price bands (per sq ft of carpet area, plus GST):**\n\n"
        . "| Tier | Rate | Typical totals |\n| --- | --- | --- |\n"
        . "| Standard | Rs 950-1,400 | 2BHK Rs 9-17 lakh, 3BHK Rs 14-25 lakh, 4BHK Rs 21-39 lakh |\n"
        . "| Premium | Rs 1,600-2,200 | 2BHK Rs 17-26 lakh, 3BHK Rs 25-40 lakh, 4BHK Rs 39-62 lakh |\n"
        . "| Luxury | Rs 2,400-3,500+ | quoted per design |\n\n"
        . "South Delhi typically runs 10-20% above Gurgaon. Modular kitchens alone run Rs 1.4-2.5 lakh basic to Rs 15 lakh+ luxury; bathrooms Rs 70,000-1.5 lakh to Rs 6-12 lakh. Excluded unless stated: appliances, loose furniture, automation hardware, GST.\n\n"
        . "**Timeline:** 3-5 weeks design with 3D sign-off, then 8-12 weeks execution for a 2-3BHK (12-16 weeks for villas with bespoke furniture).\n\n"
        . "Cost guides: /2bhk-interior-design-cost-gurgaon/, /3bhk-interior-design-cost-gurgaon/, /4bhk-interior-design-cost-gurgaon/, /modular-kitchen-cost-gurgaon/, /interior-design-cost-per-sqft-delhi/";
    $md .= footer('/services/interior-design/');
    $d = [
        'skill' => 'plan_interior_design',
        'rateBandsPerSqftCarpet_INR' => ['standard' => [950, 1400], 'premium' => [1600, 2200], 'luxury' => [2400, 3500]],
        'typicalTotalsLakh' => ['2BHK' => '9-26', '3BHK' => '14-40', '4BHK' => '21-62'],
        'timelineWeeks' => '3-5 design + 8-16 execution',
        'southDelhiUplift' => '10-20%',
        'lastReviewed' => '2026-11-30',
    ];
    return [$md, $d];
}

function skillConstruction(): array {
    $md = "## House construction with Evas Designs\n\n"
        . "Turnkey construction on your own plot in Delhi NCR: architecture, structural design, sanction drawings, approvals, grey structure, services, finishes and handover - one team, one contract, one itemised BOQ signed before work starts. Builder floors, duplexes, villas, farmhouses; stilt-plus-4 where FAR applies.\n\n"
        . "**2026-27 price bands (per sq ft of built-up area, plus GST):**\n\n"
        . "| Tier | Rate |\n| --- | --- |\n| Standard | Rs 1,500-2,800 |\n| Premium | Rs 2,800-3,800 |\n| Luxury | Rs 3,800-5,500+ |\n\n"
        . "A 2,500 sq ft home typically lands at Rs 55 lakh-1.4 crore depending on tier and scope.\n\n"
        . "**Architect + contractor, one team or two?** One design-build contract fixes responsibility and typically saves 15-25% against the overruns common in split contracts - see /architect-and-construction-contractor-delhi-ncr/.\n\n"
        . "**Approvals (Haryana):** ULB portal under the Haryana Building Code 2017, Forms BR-I/II, scrutiny fee ~Rs 10 per sq m, labour cess ~1%, 30-60 day residential sanction - details at /building-plan-approval-gurgaon-mcg-hsvp/.\n\n"
        . "**Timeline:** 14-18 months end-to-end (sanction 2-4 months, structure 6-10, finishes 3-5). Supervision: dedicated site engineer, weekly photo reports, stage-wise billing.";
    $md .= footer('/house-construction-company-gurgaon/');
    $d = [
        'skill' => 'plan_home_construction',
        'rateBandsPerSqftBuiltUp_INR' => ['standard' => [1500, 2800], 'premium' => [2800, 3800], 'luxury' => [3800, 5500]],
        'workedExample' => '2,500 sq ft home: Rs 55 lakh-1.4 crore',
        'timelineMonths' => '14-18 end-to-end',
        'approvals' => 'Haryana ULB portal, BR-I/BR-II, 30-60 day sanction; MCD for Delhi plots',
        'lastReviewed' => '2026-11-30',
    ];
    return [$md, $d];
}

function skillRenovation(): array {
    $md = "## Home renovation with Evas Designs\n\n"
        . "Complete turnkey renovation from strip-out to handover: demolition, structural repairs, full rewiring and replumbing, waterproofing, new flooring, kitchen and bathrooms, ceilings, woodwork, painting and interior fit-out - plus partial renovations and cosmetic refreshes. The studio files the RWA/society NOC itself.\n\n"
        . "**2026-27 price bands (per sq ft of carpet area, plus GST):**\n\n"
        . "| Depth | Rate |\n| --- | --- |\n| Cosmetic refresh | Rs 450-900 |\n| Partial renovation | Rs 900-1,500 |\n| Complete renovation | Rs 1,400-2,200 |\n| Gut + structural | Rs 2,200-3,500+ |\n\n"
        . "A 1,800 sq ft 3BHK: Rs 25-40 lakh complete, Rs 40-63 lakh with structural scope. Kitchens and bathrooms carry 40-50% of the budget.\n\n"
        . "**GRAP winter status (dated):** in winter 2026-27, Stage III was invoked 6 Nov, special curbs ran 5-20 Nov, revoked 17 Nov, all curbs lifted by 23 Nov 2026. During active curbs, demolition/masonry/tile-cutting stop but interior finishing usually continues. Live status: /is-construction-allowed-in-delhi-today/\n\n"
        . "**Timeline:** apartments 8-14 weeks; bungalows/villas with structural scope 4-7 months. Best start windows: Sep-Oct or Feb-Mar. Living in the house during a complete renovation is impractical - plan 3-6 months away.";
    $md .= footer('/complete-home-renovation-gurgaon/');
    $d = [
        'skill' => 'plan_home_renovation',
        'rateBandsPerSqftCarpet_INR' => ['cosmetic' => [450, 900], 'partial' => [900, 1500], 'complete' => [1400, 2200], 'gut_structural' => [2200, 3500]],
        'grapWinter2026_27' => ['stage3Invoked' => '2026-11-06', 'specialCurbs' => '2026-11-05 to 2026-11-20', 'stage3Revoked' => '2026-11-17', 'allCurbsLifted' => '2026-11-23'],
        'timelineWeeks' => '8-14 apartments; 4-7 months villas/bungalows',
        'lastReviewed' => '2026-11-30',
    ];
    return [$md, $d];
}
