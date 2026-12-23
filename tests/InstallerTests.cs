using System;
using System.IO;
using System.Threading;
using System.Runtime.InteropServices;
using Microsoft.Win32.SafeHandles;
static class InstallerTests {
    [DllImport("kernel32.dll",CharSet=CharSet.Unicode,SetLastError=true)]
    static extern SafeFileHandle CreateFile(string path,uint access,uint share,IntPtr security,uint disposition,uint flags,IntPtr template);
    static SafeFileHandle LockDirectory(string path){
        // Share read/write but not delete: real NTFS directory-rename blocker.
        var h=CreateFile(path,0x80000000,3,IntPtr.Zero,3,0x02000000,IntPtr.Zero);
        if(h.IsInvalid)throw new System.ComponentModel.Win32Exception(Marshal.GetLastWin32Error());
        return h;
    }
    static void Check(bool condition,string label){if(!condition)throw new Exception(label);Console.WriteLine("PASS "+label);}
    static int Main(){
        string root=Path.Combine(Path.GetTempPath(),"AtreyuInstallTest-"+Guid.NewGuid().ToString("N"));
        string initialCwd=Environment.CurrentDirectory;
        string target=Path.Combine(root,"program"),external=Path.Combine(root,"library");
        Directory.CreateDirectory(target);Directory.CreateDirectory(external);
        File.WriteAllText(Path.Combine(target,"Atreyu.exe"),"legacy-executable");
        File.WriteAllText(Path.Combine(target,"old-marker.txt"),"legacy");
        File.WriteAllText(Path.Combine(external,"database.json"),"fictional-library");
        try{
            using(var h=LockDirectory(target)){
                try{Installer.InstallInto(target,1200);throw new Exception("installer unexpectedly replaced a locked directory");}
                catch(IOException ex){Check(ex.Message.Contains("No se pudo liberar"),"persistent Windows directory lock reported with recovery instructions");}
                Check(File.ReadAllText(Path.Combine(target,"old-marker.txt"))=="legacy","locked original installation remains intact");
                Check(Directory.GetDirectories(root,"*.anterior-*").Length==0,"no premature backup/swap on persistent lock");
            }
            // Inherit exactly the working directory of the old app and hold a real
            // Windows directory handle until the staged payload is on disk.
            Environment.CurrentDirectory=target;
            var delayed=LockDirectory(target);
            var worker=new Thread(()=>{
                try{
                    for(int i=0;i<300;i++){
                        var staged=Directory.GetDirectories(root,"*.nuevo-*");
                        if(staged.Length>0&&File.Exists(Path.Combine(staged[0],"SHA256.txt"))){Thread.Sleep(1600);break;}
                        Thread.Sleep(100);
                    }
                }finally{delayed.Dispose();}
            });
            worker.IsBackground=true;worker.Start();
            string previous;
            try{previous=Installer.InstallInto(target,30000);}finally{worker.Join();delayed.Dispose();}
            Check(previous!=null&&File.ReadAllText(Path.Combine(previous,"old-marker.txt"))=="legacy","delayed Windows lock clears; old version preserved");
            Check(new FileInfo(Path.Combine(target,"Atreyu.exe")).Length>1000,"new verified executable installed");
            Check(File.ReadAllText(Path.Combine(external,"database.json"))=="fictional-library","library outside installation untouched");
            Check(Directory.GetDirectories(root,"*.nuevo-*").Length==0,"staging directory cleaned");
            Check(Environment.CurrentDirectory!=target,"inherited working directory released");
            var fresh=Path.Combine(root,"fresh");
            Check(Installer.InstallInto(fresh,3000)==null&&File.Exists(Path.Combine(fresh,"Atreyu.exe")),"fresh installation succeeds");
            return 0;
        }catch(Exception e){Console.Error.WriteLine(e);return 1;}
        finally{Environment.CurrentDirectory=initialCwd;if(Directory.Exists(root))Directory.Delete(root,true);}
    }
}
