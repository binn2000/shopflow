import 'package:flutter/widgets.dart';

/// From this width the staff app switches to the wide layout (navigation rail, side-by-side panels).
const double kWideBreakpoint = 900;

/// From this width the rail also shows labels beside the icons.
const double kExtendedRailBreakpoint = 1200;

/// Widest content column of ordinary pages on big screens (POS is full width).
const double kMaxContentWidth = 1100;

bool isWideWidth(double width) => width >= kWideBreakpoint;

bool isWideLayout(BuildContext context) =>
    isWideWidth(MediaQuery.sizeOf(context).width);
