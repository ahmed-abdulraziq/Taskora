import groovy.json.JsonSlurper
import java.util.Properties

plugins {
    id("com.android.application")
    // The Flutter Gradle Plugin must be applied after the Android and Kotlin Gradle plugins.
    id("dev.flutter.flutter-gradle-plugin")
}

// The store's signing key, kept out of git (see README.md). Without it a
// release build is signed with the debug key, which is fine for trying it.
val storeKey = Properties().apply {
    val file = rootProject.file("key.properties")

    if (file.exists()) {
        file.inputStream().use { load(it) }
    }
}

// The same Firebase values as the Dart side's, for pushes that come while
// the app is closed.
val firebase = rootProject.file("../firebase.json")
    .takeIf { it.exists() }
    ?.let { JsonSlurper().parse(it) as Map<*, *> }

android {
    namespace = "app.taskora.mobile"
    compileSdk = maxOf(flutter.compileSdkVersion, 37)
    ndkVersion = flutter.ndkVersion

    compileOptions {
        // flutter_local_notifications needs newer Java classes on old phones.
        isCoreLibraryDesugaringEnabled = true
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    defaultConfig {
        applicationId = "app.taskora.mobile"
        minSdk = maxOf(flutter.minSdkVersion, 24)
        targetSdk = flutter.targetSdkVersion
        versionCode = flutter.versionCode
        versionName = flutter.versionName

        firebase?.let {
            resValue("string", "google_app_id", "${it["FIREBASE_ANDROID_APP_ID"]}")
            resValue("string", "google_api_key", "${it["FIREBASE_ANDROID_API_KEY"]}")
            resValue("string", "gcm_defaultSenderId", "${it["FIREBASE_SENDER_ID"]}")
            resValue("string", "project_id", "${it["FIREBASE_PROJECT_ID"]}")
        }
    }

    buildFeatures {
        resValues = true
    }

    signingConfigs {
        if (!storeKey.isEmpty) {
            create("store") {
                storeFile = rootProject.file(storeKey.getProperty("storeFile"))
                storePassword = storeKey.getProperty("storePassword")
                keyAlias = storeKey.getProperty("keyAlias")
                keyPassword = storeKey.getProperty("keyPassword")
            }
        }
    }

    buildTypes {
        release {
            signingConfig = signingConfigs.getByName(if (storeKey.isEmpty) "debug" else "store")
        }
    }
}

kotlin {
    compilerOptions {
        jvmTarget = org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17
    }
}

dependencies {
    coreLibraryDesugaring("com.android.tools:desugar_jdk_libs:2.1.4")
}

flutter {
    source = "../.."
}
