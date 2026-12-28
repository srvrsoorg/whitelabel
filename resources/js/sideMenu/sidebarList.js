export default [
    {
        id: "0",
        name: "Overview",
        url: "/",
        icon: "grid_view",
    },
    {
        id: "1",
        name: "Servers",
        url: "/servers",
        icon: "dns",
    },
    {
        id: "2",
        name: "Billing",
        url: "/billing/wallet",
        icon: "lab_profile",
        open: true,
        children: [
            {
                id: 1,
                name: "Wallet",
                url: "/billing/wallet",
                parentId: 2,
            },
            {
                id: 5,
                name: "Usage Summary",
                url: "/billing/usage-summary",
                parentId: 2,
            },
            {
                id: 2,
                name: "Transactions",
                url: "/billing/transactions",
                parentId: 2,
            },
            {
                id: 3,
                name: "Settings",
                url: "/billing/settings",
                parentId: 2,
            },
            {
                id: 4,
                name: "Auto Recharge",
                url: "/billing/auto-recharge",
                parentId: 2,
            },
        ],
    },
    {
        id: "3",
        name: "Account",
        url: "/account/profile",
        icon: "account_box",
        children: [
            {
                id: 1,
                name: "Profile",
                url: "/account/profile",
                parentId: 3,
            },
            {
                id: 2,
                name: "Security",
                url: "/account/security",
                parentId: 3,
            },
            {
                id: 3,
                name: "Login History",
                url: "/account/login-history",
                parentId: 3,
            },
            {
                id: 4,
                name: "Activities",
                url: "/account/activities",
                parentId: 3,
            },
            {
                id: 4,
                name: "Settings",
                url: "/account/settings",
                parentId: 3,
            },
        ],
    },
    {
        id: "4",
        name: "Tickets",
        url: "/tickets",
        icon: "confirmation_number",
    },
];
