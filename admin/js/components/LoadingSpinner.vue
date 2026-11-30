/** @license MIT, https://opensource.org/license/mit */

<template>
  <svg
    class="spinner"
    fill="currentColor"
    viewBox="0 0 24 24"
    xmlns="http://www.w3.org/2000/svg"
    aria-hidden="true"
  >
    <circle class="spin1" cx="4" cy="12" r="3" />
    <circle class="spin1 spin2" cx="12" cy="12" r="3" />
    <circle class="spin1 spin3" cx="20" cy="12" r="3" />
  </svg>
</template>

<style scoped>
.spin1 {
  animation: spinner_a1 1s linear infinite;
}
.spin2 {
  animation-delay: -0.75s;
}
.spin3 {
  animation-delay: -0.5s;
}
@keyframes spinner_a1 {
  90%,
  100% {
    r: 3px;
  }
  50% {
    r: 0.25px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .spin1 {
    animation: none;
  }
}
</style>
