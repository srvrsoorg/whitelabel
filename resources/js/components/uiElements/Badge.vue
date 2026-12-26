<template>
  <span
    :class="[tone, 'inline-flex items-center rounded-sm px-[7px] py-0.5 text-xs font-medium']"
  >
    {{ $label(badgeTitle) }}
  </span>
</template>

<script>
export default{
    props: {
        badgeTitle: {
            required: true,
            type: [String, Number],
        },
        variant: {
            type: String,
            default: "primary",
        },
    },
    computed: {
        tone() {
            return {
                danger: "bg-danger/10 text-danger",
                primary: "bg-brand/10 text-brand-text",
                warning: "bg-warning/10 text-warning",
                success: "bg-success/10 text-success",
                dark: "bg-muted text-muted-fg",
            }[this.variant];
        },
    },
}
</script>
