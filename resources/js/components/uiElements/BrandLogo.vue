<template>
  <ThemedLogo
    class="h-8 w-auto max-w-[200px] object-contain object-left"
    :src="logo || '/logo/whitelabel-logo.png'"
    :dark="logo ? siteSettings.logo_dark : null"
    :alt="app_name"
  />
</template>

<script>
export default { name: "BrandLogo" };
</script>
