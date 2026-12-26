<template>
  <ThemedLogo
    v-if="small && (icon || favicon)"
    class="h-8 w-8 object-contain"
    :src="icon || favicon"
    :dark="siteSettings.icon_dark"
    :alt="app_name"
  />
  <span
    v-else-if="small"
    role="img"
    :aria-label="app_name"
    class="flex h-8 w-8 items-center justify-center rounded-lg bg-brand font-semibold uppercase text-brand-fg"
  >
    {{ app_name.charAt(0) }}
  </span>
  <ThemedLogo
    v-else
    class="h-8 w-auto max-w-[200px] object-contain object-left"
    :src="logo || '/logo/whitelabel-logo.png'"
    :dark="logo ? siteSettings.logo_dark : null"
    :alt="app_name"
  />
</template>

<script>
export default {
  name: "BrandLogo",
  props: { small: Boolean },
};
</script>
