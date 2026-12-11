<?php

/*
 * Agent networks (Sprint 18.1). The licence rules are a plain summary for checking applications,
 * not legal advice: each network confirms its own obligations with its state regulator.
 *
 * For each state:
 * - own: licence types that let an agent act in their own right (they can be contractors and can
 *   keep another agency for other work);
 * - registered: the registration that only lets someone work for a licensed agent. They must be the
 *   network's employee, supervised by its licensee in charge in that state, and can't work for
 *   another agency at the same time.
 */
return [
    'states' => [
        'NSW' => ['name' => 'New South Wales', 'regulator' => 'NSW Fair Trading', 'own' => ['Class 1 licence', 'Class 2 licence'], 'registered' => 'Assistant agent (certificate of registration)'],
        'VIC' => ['name' => 'Victoria', 'regulator' => 'Consumer Affairs Victoria', 'own' => ['Estate agent licence'], 'registered' => 'Agent\'s representative'],
        'QLD' => ['name' => 'Queensland', 'regulator' => 'Office of Fair Trading Queensland', 'own' => ['Real estate agent licence'], 'registered' => 'Real estate salesperson registration'],
        'WA' => ['name' => 'Western Australia', 'regulator' => 'Consumer Protection WA', 'own' => ['Real estate and business agent licence'], 'registered' => 'Sales representative registration'],
        'SA' => ['name' => 'South Australia', 'regulator' => 'Consumer and Business Services SA', 'own' => ['Registered land agent'], 'registered' => 'Sales representative registration'],
        'TAS' => ['name' => 'Tasmania', 'regulator' => 'Property Agents Board', 'own' => ['Property agent licence'], 'registered' => 'Property representative registration'],
        'ACT' => ['name' => 'Australian Capital Territory', 'regulator' => 'Access Canberra', 'own' => ['Class 1 licence', 'Class 2 licence'], 'registered' => 'Assistant agent registration'],
        'NT' => ['name' => 'Northern Territory', 'regulator' => 'Agents Licensing Board NT', 'own' => ['Agent\'s licence'], 'registered' => 'Agent\'s representative registration'],
    ],

    /** CPD points each agent needs a financial year. Set it to your state's requirement (Sprint 18.6). */
    'cpd_points_target' => (float) env('NETWORK_CPD_POINTS', 12),

    /** Days before a licence expires that the agent and the network are reminded. */
    'licence_reminders' => [60, 30, 7],

    /** SoldSolo's platform fee on each agent's monthly fee, as a percentage (a Stripe application fee). */
    'platform_fee_percent' => (float) env('NETWORK_PLATFORM_FEE_PERCENT', 10),

    /** Days the "finish joining" link works for. */
    'join_link_days' => 14,

    'default_agreement' => <<<'TXT'
This agreement is between you and the network named above.

1. You join the network as the type of member shown, from the date you finish joining.
2. You pay the monthly fee shown by card. It is charged each month until you or the network end the membership. The network may change the fee with 30 days' notice.
3. You keep your licence or registration current and tell the network straight away if it changes, is suspended or is cancelled. If it expires, you can't put listings on the market until it is renewed.
4. If you are registered under the network's licence, you work as the network's employee and under the supervision of its licensee in charge, and you don't work for another agency at the same time.
5. You follow the law in your state, the network's policies, and SoldSolo's terms of use.
6. Commission from sales you make through the network is paid into the network's trust account and shared as the network's commission schedule says.
7. Either side can end the membership with 30 days' notice, or straight away for a serious breach. Listings you are working on stay with the network's clients.
8. The network keeps records about you as the law requires and as its privacy policy says.
TXT,
];
