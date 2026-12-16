#!/usr/bin/env python3
"""Erzeugt CRMini.xcodeproj (Xcode 16, Format 77) für die Multiplattform-App (iOS, iPadOS, macOS).

Der Quellordner CRMini/ ist als „synchronisierte Gruppe“ eingebunden: neue Swift-Dateien und Ressourcen
werden ohne Projektänderung übernommen. Das lokale Paket CRMiniKit wird als Abhängigkeit verknüpft.
Aufruf: python3 tools/make_xcodeproj.py  (im Ordner apple/)
"""
import os

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
BUNDLE_ID = os.environ.get("CRMINI_BUNDLE_ID", "de.crmini.app")

def oid(n: int) -> str:
    return f"C0DE{n:020X}"

APP, PRODUCT, GROUP_SRC, GROUP_MAIN, GROUP_PRODUCTS, GROUP_CONFIG = oid(1), oid(2), oid(3), oid(4), oid(5), oid(6)
PH_SOURCES, PH_FRAMEWORKS, PH_RESOURCES = oid(10), oid(11), oid(12)
BF_KIT, PKG_REF, PKG_PROD = oid(20), oid(21), oid(22)
PROJECT, CL_PROJECT, CL_TARGET = oid(30), oid(31), oid(32)
CFG_P_DEBUG, CFG_P_RELEASE, CFG_T_DEBUG, CFG_T_RELEASE = oid(40), oid(41), oid(42), oid(43)
FR_INFO, FR_ENT = oid(50), oid(51)
# UI-Tests (Barrierefreiheits-Audit mit XCUIApplication.performAccessibilityAudit)
UIT, UIT_PRODUCT, UIT_GROUP, UIT_PH_SOURCES, UIT_PH_FRAMEWORKS, UIT_PH_RESOURCES = oid(60), oid(61), oid(62), oid(63), oid(64), oid(65)
UIT_PROXY, UIT_DEP, UIT_CL, UIT_CFG_DEBUG, UIT_CFG_RELEASE = oid(66), oid(67), oid(68), oid(69), oid(70)

def settings(d: dict) -> str:
    lines = []
    for k in sorted(d):
        v = d[k]
        if isinstance(v, list):
            inner = "".join(f'\n\t\t\t\t\t"{x}",' for x in v)
            lines.append(f'\t\t\t\t"{k}" = ({inner}\n\t\t\t\t);')
        else:
            lines.append(f'\t\t\t\t"{k}" = "{v}";')
    return "\n".join(lines)

project_common = {
    "ALWAYS_SEARCH_USER_PATHS": "NO",
    "ASSETCATALOG_COMPILER_GENERATE_SWIFT_ASSET_SYMBOL_EXTENSIONS": "YES",
    "CLANG_ANALYZER_NONNULL": "YES",
    "CLANG_ENABLE_MODULES": "YES",
    "CLANG_ENABLE_OBJC_ARC": "YES",
    "CLANG_WARN_DOCUMENTATION_COMMENTS": "YES",
    "ENABLE_STRICT_OBJC_MSGSEND": "YES",
    "ENABLE_USER_SCRIPT_SANDBOXING": "YES",
    "GCC_C_LANGUAGE_STANDARD": "gnu17",
    "GCC_NO_COMMON_BLOCKS": "YES",
    "IPHONEOS_DEPLOYMENT_TARGET": "17.0",
    "LOCALIZATION_PREFERS_STRING_CATALOGS": "YES",
    "MACOSX_DEPLOYMENT_TARGET": "14.0",
    "MTL_FAST_MATH": "YES",
    "SWIFT_EMIT_LOC_STRINGS": "YES",
}
project_debug = dict(project_common, **{
    "COPY_PHASE_STRIP": "NO", "DEBUG_INFORMATION_FORMAT": "dwarf", "ENABLE_TESTABILITY": "YES", "GCC_OPTIMIZATION_LEVEL": "0",
    "ONLY_ACTIVE_ARCH": "YES", "SWIFT_ACTIVE_COMPILATION_CONDITIONS": "DEBUG $(inherited)", "SWIFT_OPTIMIZATION_LEVEL": "-Onone",
    "MTL_ENABLE_DEBUG_INFO": "INCLUDE_SOURCE",
})
project_release = dict(project_common, **{
    "COPY_PHASE_STRIP": "NO", "DEBUG_INFORMATION_FORMAT": "dwarf-with-dsym", "ENABLE_NS_ASSERTIONS": "NO",
    "SWIFT_COMPILATION_MODE": "wholemodule", "MTL_ENABLE_DEBUG_INFO": "NO",
})
uitest_common = {
    "CODE_SIGN_STYLE": "Automatic",
    "CURRENT_PROJECT_VERSION": "1",
    "DEVELOPMENT_TEAM": "",
    "GENERATE_INFOPLIST_FILE": "YES",
    "MARKETING_VERSION": "1.0",
    "PRODUCT_BUNDLE_IDENTIFIER": BUNDLE_ID + ".uitests",
    "PRODUCT_NAME": "$(TARGET_NAME)",
    "SDKROOT": "auto",
    "SUPPORTED_PLATFORMS": "iphoneos iphonesimulator macosx",
    "SWIFT_VERSION": "5.0",
    "TARGETED_DEVICE_FAMILY": "1,2",
    "TEST_TARGET_NAME": "CRMini",
    "IPHONEOS_DEPLOYMENT_TARGET": "17.0",
    "MACOSX_DEPLOYMENT_TARGET": "14.0",
}

target_common = {
    "ASSETCATALOG_COMPILER_APPICON_NAME": "AppIcon",
    "ASSETCATALOG_COMPILER_GLOBAL_ACCENT_COLOR_NAME": "AccentColor",
    "CODE_SIGN_ENTITLEMENTS[sdk=macosx*]": "Config/CRMini-macOS.entitlements",
    "CODE_SIGN_STYLE": "Automatic",
    "CURRENT_PROJECT_VERSION": "1",
    "DEVELOPMENT_TEAM": "",
    "ENABLE_HARDENED_RUNTIME": "YES",
    "ENABLE_PREVIEWS": "YES",
    "GENERATE_INFOPLIST_FILE": "YES",
    "INFOPLIST_FILE": "Config/Info.plist",
    "INFOPLIST_KEY_CFBundleDisplayName": "CRMini",
    "INFOPLIST_KEY_ITSAppUsesNonExemptEncryption": "NO",
    "INFOPLIST_KEY_LSApplicationCategoryType": "public.app-category.business",
    "INFOPLIST_KEY_NSHumanReadableCopyright": "© Martin Gottwald",
    "INFOPLIST_KEY_UIApplicationSceneManifest_Generation[sdk=iphoneos*]": "YES",
    "INFOPLIST_KEY_UIApplicationSceneManifest_Generation[sdk=iphonesimulator*]": "YES",
    "INFOPLIST_KEY_UIApplicationSupportsIndirectInputEvents[sdk=iphoneos*]": "YES",
    "INFOPLIST_KEY_UIApplicationSupportsIndirectInputEvents[sdk=iphonesimulator*]": "YES",
    "INFOPLIST_KEY_UILaunchScreen_Generation[sdk=iphoneos*]": "YES",
    "INFOPLIST_KEY_UILaunchScreen_Generation[sdk=iphonesimulator*]": "YES",
    "INFOPLIST_KEY_UISupportedInterfaceOrientations_iPad": "UIInterfaceOrientationPortrait UIInterfaceOrientationPortraitUpsideDown UIInterfaceOrientationLandscapeLeft UIInterfaceOrientationLandscapeRight",
    "INFOPLIST_KEY_UISupportedInterfaceOrientations_iPhone": "UIInterfaceOrientationPortrait UIInterfaceOrientationLandscapeLeft UIInterfaceOrientationLandscapeRight",
    "LD_RUNPATH_SEARCH_PATHS[sdk=iphoneos*]": "$(inherited) @executable_path/Frameworks",
    "LD_RUNPATH_SEARCH_PATHS[sdk=iphonesimulator*]": "$(inherited) @executable_path/Frameworks",
    "LD_RUNPATH_SEARCH_PATHS[sdk=macosx*]": "$(inherited) @executable_path/../Frameworks",
    "MARKETING_VERSION": "1.0",
    "PRODUCT_BUNDLE_IDENTIFIER": BUNDLE_ID,
    "PRODUCT_NAME": "$(TARGET_NAME)",
    "SDKROOT": "auto",
    "SUPPORTED_PLATFORMS": "iphoneos iphonesimulator macosx",
    "SUPPORTS_MACCATALYST": "NO",
    "SUPPORTS_MAC_DESIGNED_FOR_IPHONE_IPAD": "NO",
    "SUPPORTS_XR_DESIGNED_FOR_IPHONE_IPAD": "NO",
    "SWIFT_VERSION": "5.0",
    "TARGETED_DEVICE_FAMILY": "1,2",
}

pbx = f"""// !$*UTF8*$!
{{
	archiveVersion = 1;
	classes = {{
	}};
	objectVersion = 77;
	objects = {{

/* Begin PBXBuildFile section */
		{BF_KIT} /* CRMiniKit in Frameworks */ = {{isa = PBXBuildFile; productRef = {PKG_PROD} /* CRMiniKit */; }};
/* End PBXBuildFile section */

/* Begin PBXContainerItemProxy section */
		{UIT_PROXY} /* PBXContainerItemProxy */ = {{
			isa = PBXContainerItemProxy;
			containerPortal = {PROJECT} /* Project object */;
			proxyType = 1;
			remoteGlobalIDString = {APP};
			remoteInfo = CRMini;
		}};
/* End PBXContainerItemProxy section */

/* Begin PBXFileReference section */
		{PRODUCT} /* CRMini.app */ = {{isa = PBXFileReference; explicitFileType = wrapper.application; includeInIndex = 0; path = CRMini.app; sourceTree = BUILT_PRODUCTS_DIR; }};
		{UIT_PRODUCT} /* CRMiniUITests.xctest */ = {{isa = PBXFileReference; explicitFileType = wrapper.cfbundle; includeInIndex = 0; path = CRMiniUITests.xctest; sourceTree = BUILT_PRODUCTS_DIR; }};
		{FR_INFO} /* Info.plist */ = {{isa = PBXFileReference; lastKnownFileType = text.plist.xml; path = Info.plist; sourceTree = "<group>"; }};
		{FR_ENT} /* CRMini-macOS.entitlements */ = {{isa = PBXFileReference; lastKnownFileType = text.plist.entitlements; path = "CRMini-macOS.entitlements"; sourceTree = "<group>"; }};
/* End PBXFileReference section */

/* Begin PBXFileSystemSynchronizedRootGroup section */
		{GROUP_SRC} /* CRMini */ = {{isa = PBXFileSystemSynchronizedRootGroup; path = CRMini; sourceTree = "<group>"; }};
		{UIT_GROUP} /* CRMiniUITests */ = {{isa = PBXFileSystemSynchronizedRootGroup; path = CRMiniUITests; sourceTree = "<group>"; }};
/* End PBXFileSystemSynchronizedRootGroup section */

/* Begin PBXFrameworksBuildPhase section */
		{PH_FRAMEWORKS} /* Frameworks */ = {{
			isa = PBXFrameworksBuildPhase;
			buildActionMask = 2147483647;
			files = (
				{BF_KIT} /* CRMiniKit in Frameworks */,
			);
			runOnlyForDeploymentPostprocessing = 0;
		}};
		{UIT_PH_FRAMEWORKS} /* Frameworks */ = {{
			isa = PBXFrameworksBuildPhase;
			buildActionMask = 2147483647;
			files = (
			);
			runOnlyForDeploymentPostprocessing = 0;
		}};
/* End PBXFrameworksBuildPhase section */

/* Begin PBXGroup section */
		{GROUP_MAIN} = {{
			isa = PBXGroup;
			children = (
				{GROUP_SRC} /* CRMini */,
				{UIT_GROUP} /* CRMiniUITests */,
				{GROUP_CONFIG} /* Config */,
				{GROUP_PRODUCTS} /* Products */,
			);
			sourceTree = "<group>";
		}};
		{GROUP_CONFIG} /* Config */ = {{
			isa = PBXGroup;
			children = (
				{FR_INFO} /* Info.plist */,
				{FR_ENT} /* CRMini-macOS.entitlements */,
			);
			path = Config;
			sourceTree = "<group>";
		}};
		{GROUP_PRODUCTS} /* Products */ = {{
			isa = PBXGroup;
			children = (
				{PRODUCT} /* CRMini.app */,
				{UIT_PRODUCT} /* CRMiniUITests.xctest */,
			);
			name = Products;
			sourceTree = "<group>";
		}};
/* End PBXGroup section */

/* Begin PBXNativeTarget section */
		{APP} /* CRMini */ = {{
			isa = PBXNativeTarget;
			buildConfigurationList = {CL_TARGET} /* Build configuration list for PBXNativeTarget "CRMini" */;
			buildPhases = (
				{PH_SOURCES} /* Sources */,
				{PH_FRAMEWORKS} /* Frameworks */,
				{PH_RESOURCES} /* Resources */,
			);
			buildRules = (
			);
			dependencies = (
			);
			fileSystemSynchronizedGroups = (
				{GROUP_SRC} /* CRMini */,
			);
			name = CRMini;
			packageProductDependencies = (
				{PKG_PROD} /* CRMiniKit */,
			);
			productName = CRMini;
			productReference = {PRODUCT} /* CRMini.app */;
			productType = "com.apple.product-type.application";
		}};
		{UIT} /* CRMiniUITests */ = {{
			isa = PBXNativeTarget;
			buildConfigurationList = {UIT_CL} /* Build configuration list for PBXNativeTarget "CRMiniUITests" */;
			buildPhases = (
				{UIT_PH_SOURCES} /* Sources */,
				{UIT_PH_FRAMEWORKS} /* Frameworks */,
				{UIT_PH_RESOURCES} /* Resources */,
			);
			buildRules = (
			);
			dependencies = (
				{UIT_DEP} /* PBXTargetDependency */,
			);
			fileSystemSynchronizedGroups = (
				{UIT_GROUP} /* CRMiniUITests */,
			);
			name = CRMiniUITests;
			productName = CRMiniUITests;
			productReference = {UIT_PRODUCT} /* CRMiniUITests.xctest */;
			productType = "com.apple.product-type.bundle.ui-testing";
		}};
/* End PBXNativeTarget section */

/* Begin PBXProject section */
		{PROJECT} /* Project object */ = {{
			isa = PBXProject;
			attributes = {{
				BuildIndependentTargetsInParallel = 1;
				LastSwiftUpdateCheck = 1600;
				LastUpgradeCheck = 1600;
				TargetAttributes = {{
					{APP} = {{
						CreatedOnToolsVersion = 16.0;
					}};
					{UIT} = {{
						CreatedOnToolsVersion = 16.0;
						TestTargetID = {APP};
					}};
				}};
			}};
			buildConfigurationList = {CL_PROJECT} /* Build configuration list for PBXProject "CRMini" */;
			developmentRegion = de;
			hasScannedForEncodings = 0;
			knownRegions = (
				de,
				Base,
			);
			mainGroup = {GROUP_MAIN};
			minimizedProjectReferenceProxies = 1;
			packageReferences = (
				{PKG_REF} /* XCLocalSwiftPackageReference "CRMiniKit" */,
			);
			preferredProjectObjectVersion = 77;
			productRefGroup = {GROUP_PRODUCTS} /* Products */;
			projectDirPath = "";
			projectRoot = "";
			targets = (
				{APP} /* CRMini */,
				{UIT} /* CRMiniUITests */,
			);
		}};
/* End PBXProject section */

/* Begin PBXResourcesBuildPhase section */
		{PH_RESOURCES} /* Resources */ = {{
			isa = PBXResourcesBuildPhase;
			buildActionMask = 2147483647;
			files = (
			);
			runOnlyForDeploymentPostprocessing = 0;
		}};
		{UIT_PH_RESOURCES} /* Resources */ = {{
			isa = PBXResourcesBuildPhase;
			buildActionMask = 2147483647;
			files = (
			);
			runOnlyForDeploymentPostprocessing = 0;
		}};
/* End PBXResourcesBuildPhase section */

/* Begin PBXSourcesBuildPhase section */
		{PH_SOURCES} /* Sources */ = {{
			isa = PBXSourcesBuildPhase;
			buildActionMask = 2147483647;
			files = (
			);
			runOnlyForDeploymentPostprocessing = 0;
		}};
		{UIT_PH_SOURCES} /* Sources */ = {{
			isa = PBXSourcesBuildPhase;
			buildActionMask = 2147483647;
			files = (
			);
			runOnlyForDeploymentPostprocessing = 0;
		}};
/* End PBXSourcesBuildPhase section */

/* Begin PBXTargetDependency section */
		{UIT_DEP} /* PBXTargetDependency */ = {{
			isa = PBXTargetDependency;
			target = {APP} /* CRMini */;
			targetProxy = {UIT_PROXY} /* PBXContainerItemProxy */;
		}};
/* End PBXTargetDependency section */

/* Begin XCBuildConfiguration section */
		{CFG_P_DEBUG} /* Debug */ = {{
			isa = XCBuildConfiguration;
			buildSettings = {{
{settings(project_debug)}
			}};
			name = Debug;
		}};
		{CFG_P_RELEASE} /* Release */ = {{
			isa = XCBuildConfiguration;
			buildSettings = {{
{settings(project_release)}
			}};
			name = Release;
		}};
		{CFG_T_DEBUG} /* Debug */ = {{
			isa = XCBuildConfiguration;
			buildSettings = {{
{settings(target_common)}
			}};
			name = Debug;
		}};
		{CFG_T_RELEASE} /* Release */ = {{
			isa = XCBuildConfiguration;
			buildSettings = {{
{settings(target_common)}
			}};
			name = Release;
		}};
		{UIT_CFG_DEBUG} /* Debug */ = {{
			isa = XCBuildConfiguration;
			buildSettings = {{
{settings(uitest_common)}
			}};
			name = Debug;
		}};
		{UIT_CFG_RELEASE} /* Release */ = {{
			isa = XCBuildConfiguration;
			buildSettings = {{
{settings(uitest_common)}
			}};
			name = Release;
		}};
/* End XCBuildConfiguration section */

/* Begin XCConfigurationList section */
		{CL_PROJECT} /* Build configuration list for PBXProject "CRMini" */ = {{
			isa = XCConfigurationList;
			buildConfigurations = (
				{CFG_P_DEBUG} /* Debug */,
				{CFG_P_RELEASE} /* Release */,
			);
			defaultConfigurationIsVisible = 0;
			defaultConfigurationName = Release;
		}};
		{CL_TARGET} /* Build configuration list for PBXNativeTarget "CRMini" */ = {{
			isa = XCConfigurationList;
			buildConfigurations = (
				{CFG_T_DEBUG} /* Debug */,
				{CFG_T_RELEASE} /* Release */,
			);
			defaultConfigurationIsVisible = 0;
			defaultConfigurationName = Release;
		}};
		{UIT_CL} /* Build configuration list for PBXNativeTarget "CRMiniUITests" */ = {{
			isa = XCConfigurationList;
			buildConfigurations = (
				{UIT_CFG_DEBUG} /* Debug */,
				{UIT_CFG_RELEASE} /* Release */,
			);
			defaultConfigurationIsVisible = 0;
			defaultConfigurationName = Release;
		}};
/* End XCConfigurationList section */

/* Begin XCLocalSwiftPackageReference section */
		{PKG_REF} /* XCLocalSwiftPackageReference "CRMiniKit" */ = {{
			isa = XCLocalSwiftPackageReference;
			relativePath = CRMiniKit;
		}};
/* End XCLocalSwiftPackageReference section */

/* Begin XCSwiftPackageProductDependency section */
		{PKG_PROD} /* CRMiniKit */ = {{
			isa = XCSwiftPackageProductDependency;
			productName = CRMiniKit;
		}};
/* End XCSwiftPackageProductDependency section */
	}};
	rootObject = {PROJECT} /* Project object */;
}}
"""

scheme = f"""<?xml version="1.0" encoding="UTF-8"?>
<Scheme LastUpgradeVersion = "1600" version = "1.7">
   <BuildAction parallelizeBuildables = "YES" buildImplicitDependencies = "YES">
      <BuildActionEntries>
         <BuildActionEntry buildForTesting = "YES" buildForRunning = "YES" buildForProfiling = "YES" buildForArchiving = "YES" buildForAnalyzing = "YES">
            <BuildableReference BuildableIdentifier = "primary" BlueprintIdentifier = "{APP}" BuildableName = "CRMini.app" BlueprintName = "CRMini" ReferencedContainer = "container:CRMini.xcodeproj">
            </BuildableReference>
         </BuildActionEntry>
      </BuildActionEntries>
   </BuildAction>
   <TestAction buildConfiguration = "Debug" selectedDebuggerIdentifier = "Xcode.DebuggerFoundation.Debugger.LLDB" selectedLauncherIdentifier = "Xcode.DebuggerFoundation.Launcher.LLDB" shouldUseLaunchSchemeArgsEnv = "YES">
      <Testables>
         <TestableReference skipped = "NO">
            <BuildableReference BuildableIdentifier = "primary" BlueprintIdentifier = "{UIT}" BuildableName = "CRMiniUITests.xctest" BlueprintName = "CRMiniUITests" ReferencedContainer = "container:CRMini.xcodeproj">
            </BuildableReference>
         </TestableReference>
      </Testables>
   </TestAction>
   <LaunchAction buildConfiguration = "Debug" selectedDebuggerIdentifier = "Xcode.DebuggerFoundation.Debugger.LLDB" selectedLauncherIdentifier = "Xcode.DebuggerFoundation.Launcher.LLDB" launchStyle = "0" useCustomWorkingDirectory = "NO" ignoresPersistentStateOnLaunch = "NO" debugDocumentVersioning = "YES" debugServiceExtension = "internal" allowLocationSimulation = "YES">
      <BuildableProductRunnable runnableDebuggingMode = "0">
         <BuildableReference BuildableIdentifier = "primary" BlueprintIdentifier = "{APP}" BuildableName = "CRMini.app" BlueprintName = "CRMini" ReferencedContainer = "container:CRMini.xcodeproj">
         </BuildableReference>
      </BuildableProductRunnable>
   </LaunchAction>
   <ProfileAction buildConfiguration = "Release" shouldUseLaunchSchemeArgsEnv = "YES" savedToolIdentifier = "" useCustomWorkingDirectory = "NO" debugDocumentVersioning = "YES">
   </ProfileAction>
   <AnalyzeAction buildConfiguration = "Debug">
   </AnalyzeAction>
   <ArchiveAction buildConfiguration = "Release" revealArchiveInOrganizer = "YES">
   </ArchiveAction>
</Scheme>
"""

proj = os.path.join(ROOT, "CRMini.xcodeproj")
os.makedirs(os.path.join(proj, "xcshareddata", "xcschemes"), exist_ok=True)
with open(os.path.join(proj, "project.pbxproj"), "w") as f:
    f.write(pbx)
with open(os.path.join(proj, "xcshareddata", "xcschemes", "CRMini.xcscheme"), "w") as f:
    f.write(scheme)
print("geschrieben:", proj)
