import 'package:material_ui/material_ui.dart';

import '../api/types.dart';
import '../ui/dialogs.dart';
import '../ui/kit.dart';

List<Option<int>> peopleOptions(List<Person> people) => [
  for (final person in people)
    Option(person.id, person.name, lead: Avatar.of(person, size: 28)),
];

/// A name with its colour next to it.
class DotLabel extends StatelessWidget {
  const DotLabel({
    required this.color,
    required this.label,
    this.size = TextSize.small,
    this.textColor,
    super.key,
  });

  final String color;
  final String label;
  final TextSize size;
  final Color? textColor;

  @override
  Widget build(BuildContext context) => Row(
    mainAxisSize: MainAxisSize.min,
    spacing: 6,
    children: [
      Dot(color, size: 8),
      Flexible(
        child: Say(label, size: size, color: textColor, lines: 1),
      ),
    ],
  );
}
