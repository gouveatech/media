# MediaPicker accessibility

The picker renders a `fieldset` and `legend`, one native radio per choice, and an explicit `label` association.
Native controls provide keyboard operation and form submission without JavaScript. Preview images have caller
provided alternative text; an empty `alt` is allowed when the visible label already names the choice.

The bundled CSS wraps labels and uses a two-dimensional responsive grid with a visible `:focus-within` outline.
Colors come from the Design System tokens, with fallbacks when the tokens are absent, so the picker follows the light
and dark themes. Automated browser checks cover the 1920, 1440, 1024, 768, 430, 390 and 360 CSS-pixel widths in both
themes: control-label association, computed contrast of labels and of the legend against the fieldset and the page,
two pickers on one page (unique ids, separate radio groups, escaped text) and a trusted-keyboard flow (Tab to the
checked radio, ArrowDown to change it, Tab to the submit button, Enter to submit). Each width runs in a separate real-Chrome process with an exact DevTools
viewport override, including on Windows. These checks do not constitute a WCAG conformance claim or a screen-reader
test.
