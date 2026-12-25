<template>
  <button type="button" aria-label="Refresh" v-tooltip="'Refresh'" class="btn btn-neutral btn-icon">
    <Icon name="refresh" :class="{ 'animate-spin': loading }" />
  </button>
</template>

<script>
export default {
  name: "RefreshButton",
  props: { loading: Boolean },
};
</script>
