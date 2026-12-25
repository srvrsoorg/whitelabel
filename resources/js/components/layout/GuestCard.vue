<template>
  <div class="flex min-h-screen flex-col items-center justify-center px-4 py-16">
    <div class="absolute right-4 top-4"><ThemeToggle /></div>
    <BrandLogo class="mb-6" />
    <div :class="['panel w-full p-6', wide ? 'max-w-2xl' : 'max-w-md']">
      <slot />
    </div>
  </div>
</template>

<script>
import ThemeToggle from "@/components/layout/ThemeToggle.vue";

export default {
  name: "GuestCard",
  components: { ThemeToggle },
  props: { wide: Boolean },
};
</script>
