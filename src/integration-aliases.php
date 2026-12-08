<?php

/*
 * Builder's Library is shared with the ExpressionEngine add-on, which names Tokens' content-source
 * types by their EE names (Builder EE still supports Tokens 1.3, from before the shared platform
 * layer). In Craft those types are the platform's; give them the EE names too.
 */
foreach (['CellKey', 'ContentSource', 'SourceCell'] as $type) {
    $alias = 'BisonDigital\\Variflow\\EE\\Integration\\' . $type;
    $real = 'BisonDigital\\Variflow\\Platform\\Integration\\' . $type;
    if (! class_exists($alias, false) && ! interface_exists($alias, false) && (class_exists($real) || interface_exists($real))) {
        class_alias($real, $alias);
    }
}
