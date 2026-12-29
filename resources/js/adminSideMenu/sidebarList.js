export default [
    {
        name: "Dashboard",
        icon: "grid_view",
        url: "/admin",
    },
    {
        name: "Users",
        icon: "groups",
        url: "/admin/users",
    },
    {
        name: "Servers",
        icon: "dns",
        url: "/admin/servers",
    },
    {
        name: "Tickets",
        icon: "confirmation_number",
        url: "/admin/tickets",
    },
    {
        name: "Billing",
        icon: "lab_profile",
        open: true,
        children: [
            {
                name: "Transactions",
                url: "/admin/transaction",
            },
            {
                name: "Promo Codes",
                url: "/admin/billing/promoCode",
            },
            {
                name: "Taxes",
                url: "/admin/billing/taxes",
            },
            {
                name: "Billing Settings",
                url: "/admin/billing/settings",
            },
        ],
    },
    {
        name: "Integrations",
        icon: "rule_settings",
        children: [
            {
                name: "Cloud Providers & Plans",
                url: "/admin/integration/cloud-platforms",
            },
            {
                name: "Payment",
                url: "/admin/integration/payment",
            },
            {
                name: "SMTP",
                url: "/admin/integration/smtp",
            },
            {
                name: "Webhooks",
                url: "/admin/integration/webhooks",
            },
        ],
    },
    {
        name: "Settings",
        icon: "settings",
        children: [
            {
                name: "Site Settings",
                url: "/admin/billing-settings",
            },
            {
                name: "Legal Links",
                url: "/admin/other-settings",
            },
        ],
    },
    {
        name: "Admin Activities",
        icon: "history",
        url: "/admin/activity",
    },
];
