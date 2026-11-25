import 'material/styles/base';
import 'material/themes/ocean';
import 'material/elements/preupgrade.css';
import rippleCss from 'material/elements/css/ripple.css' with { type: 'text' };
import cardCss from 'material/elements/css/card.css' with { type: 'text' };
import 'material/elements/css';
import {
  registerStyles,
  defineButton,
  defineCard,
  defineChips,
  defineDialog,
  defineExtendedFab,
  defineIconButton,
  defineNavigationBar,
  defineProgress,
  defineRadios,
  defineSelect,
  defineSnackbar,
  defineTextField,
  defineTopAppBar,
} from 'material/elements';

// Shadow roots do not inherit document classes, so append Material Symbols rules
// to the shared ripple stylesheet adopted by every custom element.
const shadowIconCss = `
.material-symbols-outlined {
  font-family: 'Material Symbols Outlined';
  font-weight: normal;
  font-style: normal;
  font-size: 20px;
  line-height: 1;
  letter-spacing: normal;
  text-transform: none;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  white-space: nowrap;
  word-wrap: normal;
  direction: ltr;
  -webkit-font-smoothing: antialiased;
  text-rendering: optimizeLegibility;
  font-feature-settings: 'liga';
}
.mtrl-icon-button .material-symbols-outlined,
.mtrl-navigation-bar__icon .material-symbols-outlined,
.mtrl-extended-fab .material-symbols-outlined {
  font-size: 24px;
}
.mtrl-chip .material-symbols-outlined {
  font-size: 18px;
}
`;

const customCardCss = `
.mtrl-card {
  border-radius: var(--task-card-radius, var(--mtrl-sys-shape-corner-medium, 12px)) !important;
}
.mtrl-card__header {
  padding: 14px 16px 8px;
  gap: 12px;
}
.mtrl-card__header-text {
  min-width: 0;
  flex: 1 1 auto;
}
.mtrl-card__header-title {
  font-size: 15px !important;
  line-height: 20px !important;
  font-weight: 700 !important;
  white-space: normal !important;
  overflow: visible !important;
  text-overflow: clip !important;
  word-break: break-word;
}
.mtrl-card__header-subtitle {
  font-size: 12px !important;
  line-height: 16px !important;
  white-space: normal !important;
  word-break: break-word;
}
`;

export function initMaterialComponents() {
  registerStyles({
    ripple: `${rippleCss}\n${shadowIconCss}`,
    card: `${cardCss}\n${customCardCss}`,
  });

  defineTopAppBar();
  defineNavigationBar();
  defineButton();
  defineIconButton();
  defineExtendedFab();
  defineCard();
  defineChips();
  defineDialog();
  defineProgress();
  defineRadios();
  defineSelect();
  defineSnackbar();
  defineTextField();
}
