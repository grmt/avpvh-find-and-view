/** @type {import('stylelint').Config} */
export default {
  // Layout is Oxfmt's job (`lint:format`); Stylelint checks the CSS itself.
  extends: ['stylelint-config-standard'],
  rules: {
    // Our classes are kebab-case; InstantSearch's widgets bring their own `ais-*` names.
    'selector-class-pattern': [
      '^(ais-[A-Za-z]+(-[A-Za-z]+)*(--[a-z]+)?|[a-z][a-z0-9]*(-[a-z0-9]+)*)$',
      { message: selector => `Expected class selector "${selector}" to be kebab-case` },
    ],
    // Rules are grouped by component, not by specificity; reordering them would change the cascade.
    'no-descending-specificity': null,
  },
};
