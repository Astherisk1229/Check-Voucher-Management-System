' ============================================================
'  DK Trading - Check Voucher Management System
'  Launcher.
'
'  Runs start.cmd with the console window hidden. Without this
'  shim a black terminal sits on the clerk's desktop for as long
'  as the app is open, and closing it kills the app.
' ============================================================
Option Explicit

Dim shell, fso, here
Set shell = CreateObject("WScript.Shell")
Set fso   = CreateObject("Scripting.FileSystemObject")

here = fso.GetParentFolderName(WScript.ScriptFullName)

' 0 = hidden window, False = do not wait for it to finish
shell.CurrentDirectory = here
shell.Run """" & here & "\start.cmd""", 0, False
