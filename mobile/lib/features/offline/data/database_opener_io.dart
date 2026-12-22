import 'package:path/path.dart' as p;
import 'package:path_provider/path_provider.dart';
import 'package:sembast/sembast_io.dart';

/// Mobile / desktop: a file in the app's documents folder.
Future<Database> openOfflineDatabase() async {
  final dir = await getApplicationDocumentsDirectory();
  return databaseFactoryIo.openDatabase(
    p.join(dir.path, 'shopflow_offline.db'),
  );
}
