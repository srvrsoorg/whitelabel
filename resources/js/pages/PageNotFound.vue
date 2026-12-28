<template>
  <GuestCard :title="$t('Page not found')" :text="$t('The link may be old, or the address has a typo.')">
    <router-link :to="{ name: 'dashboard' }" class="btn btn-brand mt-6 w-full">
      <Icon name="back" /> {{ $t("Back to dashboard") }}
    </router-link>
  </GuestCard>
</template>
