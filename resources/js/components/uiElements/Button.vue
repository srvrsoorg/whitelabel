<template>
  <button type="submit" :class="['btn', `btn-${variant}`]">
    <slot />
  </button>
</template>

<script>
export default {
  props: {
    variant: {
      type: String,
      default: "brand",
    },
  },
};
</script>
