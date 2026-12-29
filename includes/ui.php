<?php
/*
 * Small pieces of HTML that are used on more than one page.
 */

const DROP_PATH = 'M24 2C24 2 4 25 4 38a20 20 0 0 0 40 0C44 25 24 2 24 2Z';
const HOSPITAL_NOTICE = 'Final blood matching and screening is done by the hospital.';

// A blood drop with a group written inside. The colour fills from the bottom.
function dropSvg(string $group): string
{
    return '<svg viewBox="0 0 48 60" aria-hidden="true"><path class="drop-outline" d="' . DROP_PATH . '"/>'
         . '<path class="drop-fill" d="' . DROP_PATH . '"/></svg><span>' . e($group) . '</span>';
}

// Eight drop-shaped buttons to choose one blood group.
function bloodGroupPicker(string $fieldName, string $selected, bool $required = false): void
{
    echo '<div class="drops">';
    foreach (BLOOD_GROUPS as $group) {
        $checked = $group === $selected ? ' checked' : '';
        $must = $required ? ' required' : '';
        echo '<label class="drop"><input type="radio" name="' . $fieldName . '" value="' . e($group) . '"' . $checked . $must . '>'
           . dropSvg($group) . '</label>';
    }
    echo '</div>';
}

// Eight drops that fill when that donor group is compatible with the patient.
function compatibleDrops(string $patientGroup): void
{
    echo '<div class="drops drops-result" data-compatible-drops aria-hidden="true">';
    foreach (BLOOD_GROUPS as $index => $group) {
        $on = $patientGroup !== '' && canDonateTo($group, $patientGroup) ? ' is-on' : '';
        echo '<div class="drop' . $on . '" data-group="' . e($group) . '" style="--i:' . $index . '">' . dropSvg($group) . '</div>';
    }
    echo '</div>';
}

function cityOptions(string $selected, string $firstLabel): void
{
    echo '<option value="">' . e($firstLabel) . '</option>';
    foreach (array_keys(PLACES) as $city) {
        echo '<option' . ($city === $selected ? ' selected' : '') . '>' . e($city) . '</option>';
    }
}

// Areas are grouped by city. JavaScript keeps only the areas of the chosen city.
function areaOptions(string $selectedCity, string $selectedArea, string $firstLabel): void
{
    echo '<option value="">' . e($firstLabel) . '</option>';
    foreach (PLACES as $city => $areas) {
        echo '<optgroup label="' . e($city) . '">';
        foreach ($areas as $area) {
            $selected = $area === $selectedArea && ($selectedCity === '' || $city === $selectedCity) ? ' selected' : '';
            echo '<option' . $selected . '>' . e($area) . '</option>';
        }
        echo '</optgroup>';
    }
}

// The error text under a form field. It prints nothing when the field is fine.
function fieldError(array $errors, string $field): void
{
    if (isset($errors[$field])) {
        echo '<p class="field-error" id="' . $field . '-error">' . e($errors[$field]) . '</p>';
    }
}

// Tells screen readers that a field has an error.
function errorAttributes(array $errors, string $field): string
{
    return isset($errors[$field]) ? ' aria-invalid="true" aria-describedby="' . $field . '-error"' : '';
}

// Light red blood cells and feathers that drift behind the page. Home and About show more of them.
function floatingBackground(bool $isMainPage): void
{
    $drawings = [
        'feather' => '<path d="M10 58C12 44 14 32 24 20M12 46C4 34 10 12 34 3 38 24 30 42 12 46Z"/>',
        // A round cell with the soft dent in the middle
        'cell'    => '<ellipse cx="24" cy="30" rx="22" ry="19"/><ellipse class="cell-dent" cx="25" cy="31" rx="11" ry="8.5"/>',
    ];

    // shape, left %, width in px, seconds for one trip, start point in seconds, sideways drift in px
    $shapes = [
        ['cell', 6, 26, 34, 5, 30],      ['feather', 91, 34, 42, 24, -46],
        ['cell', 78, 18, 30, 12, -24],   ['feather', 30, 28, 46, 33, 40],
        ['cell', 52, 22, 38, 27, 28],    ['cell', 95, 30, 36, 6, -30],
        ['feather', 14, 30, 44, 15, 44], ['cell', 40, 16, 32, 10, -22],
        ['feather', 66, 26, 48, 9, -38], ['cell', 22, 20, 40, 34, 26],
    ];
    if (!$isMainPage) {
        $shapes = array_slice($shapes, 0, 6);
    }

    echo '<div class="floating' . ($isMainPage ? ' floating-main' : '') . '" aria-hidden="true">';
    foreach ($shapes as [$shape, $left, $width, $seconds, $start, $drift]) {
        echo '<svg class="float-' . $shape . '" viewBox="0 0 48 60" style="left:' . $left . '%;width:' . $width . 'px;--time:'
           . $seconds . 's;--start:-' . $start . 's;--drift:' . $drift . 'px">' . $drawings[$shape] . '</svg>';
    }
    echo '</div>';
}

function heartbeatLine(): string
{
    // The same beat is drawn six times, so it keeps its shape on wide and narrow screens
    $line = 'M0 22' . str_repeat('h92l6-6 6 6h8l7-15 9 29 8-20 5 6h59', 6);

    return '<svg class="heartbeat" viewBox="0 0 1200 40" preserveAspectRatio="xMinYMid slice" aria-hidden="true">'
         . '<path class="heartbeat-base" d="' . $line . '"/>'
         . '<path class="heartbeat-live" pathLength="100" d="' . $line . '"/></svg>';
}
