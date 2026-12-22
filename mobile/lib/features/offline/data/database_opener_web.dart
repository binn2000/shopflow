import 'package:sembast_web/sembast_web.dart';

/// Web: IndexedDB. The browser can wipe it (clearing site data), which is why the app warns while sales are unsynced.
Future<Database> openOfflineDatabase() =>
    databaseFactoryWeb.openDatabase('shopflow_offline');
