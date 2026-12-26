<template>
  <button type="button" :aria-label="$t('Refresh')" v-tooltip="$t('Refresh')" class="btn btn-neutral btn-icon">
    <Icon name="refresh" :class="{ 'animate-spin': loading }" />
  </button>
</template>

<script>
export default {
  name: "RefreshButton",
  props: { loading: Boolean },
};
</script>
