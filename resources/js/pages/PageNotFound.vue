<template>
  <GuestCard>
    <div class="py-6 text-center">
      <p class="font-mono text-sm font-medium text-brand-text">404</p>
      <h1 class="mt-2 text-2xl font-semibold tracking-tight">{{ $t("Page not found") }}</h1>
      <p class="mt-2 text-sm text-muted-fg">{{ $t("Sorry, we couldn't find the page you're looking for.") }}</p>
      <router-link :to="{ name: 'dashboard' }" class="btn btn-brand mt-6">
        <Icon name="back" /> {{ $t("Back to dashboard") }}
      </router-link>
    </div>
  </GuestCard>
</template>
