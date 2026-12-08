; ============================================================
;  DK Trading - Check Voucher Management System
;  Inno Setup script.
;
;  Compiled by GitHub Actions on each tagged release; the output
;  is the single setup.exe published to the Releases page.
;
;  Build locally with:  iscc installer\setup.iss
; ============================================================

#define AppName      "DK Trading Check Voucher"
#define AppShortName "CheckVoucher"
#define AppPublisher "DK Trading"
#ifndef AppVersion
  #define AppVersion "0.1.0"
#endif

[Setup]
AppId={{8B3C5A21-9F4D-4E27-A6B1-7C2E9D4F8A33}
AppName={#AppName}
AppVersion={#AppVersion}
AppPublisher={#AppPublisher}
DefaultDirName={autopf}\{#AppShortName}
DefaultGroupName={#AppName}
DisableProgramGroupPage=yes
OutputDir=..\dist
OutputBaseFilename=DKTradingCheckVoucher-Setup-{#AppVersion}
Compression=lzma2/max
SolidCompression=yes
WizardStyle=modern
; Per-machine install needs admin; the data folder is per-user and
; is created by the launcher, not by this installer.
PrivilegesRequired=admin
ArchitecturesInstallIn64BitMode=x64compatible
UninstallDisplayIcon={app}\app\public\assets\img\app.ico

[Languages]
Name: "english"; MessagesFile: "compiler:Default.isl"

[Tasks]
Name: "desktopicon"; Description: "Create a shortcut on the desktop"; \
  GroupDescription: "Shortcuts:"; Flags: checkedonce

[Files]
; The whole application, including the portable PHP runtime that
; GitHub Actions downloads into app\php before compiling.
Source: "..\build\app\*"; DestDir: "{app}\app"; \
  Flags: ignoreversion recursesubdirs createallsubdirs

[Icons]
Name: "{group}\{#AppName}";           Filename: "{app}\app\launcher\start.vbs"; \
  IconFilename: "{app}\app\public\assets\img\app.ico"
Name: "{autodesktop}\{#AppName}";     Filename: "{app}\app\launcher\start.vbs"; \
  IconFilename: "{app}\app\public\assets\img\app.ico"; Tasks: desktopicon
Name: "{group}\Uninstall {#AppName}"; Filename: "{uninstallexe}"

[Run]
Filename: "{app}\app\launcher\start.vbs"; \
  Description: "Open {#AppName} now"; \
  Flags: shellexec postinstall nowait skipifsilent

[UninstallDelete]
; Remove only what we installed. The vouchers live in the user's
; LocalAppData folder and are deliberately left behind - uninstalling
; an application must never destroy the company's financial records.
Type: filesandordirs; Name: "{app}\app"

[Messages]
; Shown on the final page so the clerk knows where the data lives.
FinishedLabel=Setup has installed {#AppName}.%n%nYour vouchers are stored in your user folder, not in the program folder, so they are kept safe when the program is updated or removed.
