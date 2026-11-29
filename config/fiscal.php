<?php

return [

    /*
     * Fiscal emission switch. Off until the fiscal channel is validated for
     * the country in scope: rolling the fiscal rollout back means turning it
     * off, never renumbering issued documents.
     */
    'emission_enabled' => env('FISCAL_EMISSION_ENABLED', false),

    /*
     * The receipt delivery switch. Off stops the store from mailing its
     * receipts to customers; it does NOT stop the fiscal emission, and the
     * fiscal emission switch does not stop the delivery of a receipt that was
     * already issued.
     *
     * It is ON by default because the delivery is not a fiscal channel: it
     * does not depend on the Portal adapter, and the store's own mail
     * transport is the store's business. The switch exists so the maintainer
     * can stop the mail without a deploy.
     */
    'delivery_enabled' => env('FISCAL_DELIVERY_ENABLED', true),

    /*
     * The fiscal environment the store emits in. The environment decides
     * WHICH deployment row is used (testing or production), and the
     * deployment row decides the provider.
     *
     * It is a switch between two channels, not a country: the country is in
     * the fiscal profile, as data.
     */
    'environment' => env('FISCAL_ENVIRONMENT', 'testing'),

];
