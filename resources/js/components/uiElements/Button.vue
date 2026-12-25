<template>
  <button type="submit" :class="['btn', `btn-${variant}`]">
    <slot />
  </button>
</template>

<script>
export default {
  props: {
    // brand, neutral or danger
    variant: {
      type: String,
      default: "brand",
    },
  },
};
</script>
