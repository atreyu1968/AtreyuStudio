using System;
using System.IO;
using System.IO.Compression;
using System.Reflection;
using System.Security.Cryptography;
using System.Windows.Forms;
using System.Diagnostics;
using System.Drawing;
using System.Collections.Generic;
using System.Threading;
using System.Threading.Tasks;

[assembly:AssemblyTitle("Atreyu EPUB Studio - Instalador y actualizador")]
[assembly:AssemblyVersion("3.0.0.5")]
static class Installer {
    public static readonly string InstallDir=Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData),"Programs","Atreyu EPUB Studio");
    const string Version="3.0.0 RC5";
    static string Hash(string path){using(var s=File.OpenRead(path))using(var h=SHA256.Create())return BitConverter.ToString(h.ComputeHash(s)).Replace("-","").ToLowerInvariant();}
    public static void Extract(string dest){
        Directory.CreateDirectory(dest);
        string root=Path.GetFullPath(dest).TrimEnd(new char[] { Path.DirectorySeparatorChar })+Path.DirectorySeparatorChar;
        using(var stream=Assembly.GetExecutingAssembly().GetManifestResourceStream("Atreyu.payload.zip"))
        using(var z=new ZipArchive(stream,ZipArchiveMode.Read,false)){
            foreach(var e in z.Entries){
                if(!e.FullName.StartsWith("Atreyu/",StringComparison.Ordinal)||e.FullName.Contains("\\"))throw new IOException("Ruta no válida en el instalador.");
                string rel=e.FullName.Substring(7);
                if(rel.Length==0)continue;
                string file=Path.GetFullPath(Path.Combine(root,rel.Replace('/',Path.DirectorySeparatorChar)));
                if(!file.StartsWith(root,StringComparison.OrdinalIgnoreCase))throw new IOException("Ruta fuera del destino.");
                if(e.Name.Length==0){Directory.CreateDirectory(file);continue;}
                Directory.CreateDirectory(Path.GetDirectoryName(file));
                using(var input=e.Open())using(var output=new FileStream(file,FileMode.CreateNew,FileAccess.Write,FileShare.None))input.CopyTo(output);
            }
        }
        foreach(string line in File.ReadAllLines(Path.Combine(root,"SHA256.txt"))){
            if(line.Trim().Length==0)continue;
            int sep=line.IndexOf("  ",StringComparison.Ordinal);
            if(sep!=64)throw new IOException("Manifiesto no válido.");
            string file=Path.GetFullPath(Path.Combine(root,line.Substring(sep+2).Replace('/',Path.DirectorySeparatorChar)));
            if(!file.StartsWith(root,StringComparison.OrdinalIgnoreCase)||!File.Exists(file)||Hash(file)!=line.Substring(0,64))throw new IOException("No se pudo verificar "+line.Substring(sep+2));
        }
        if(!File.Exists(Path.Combine(root,"Atreyu.exe")))throw new IOException("Falta el ejecutable.");
    }
    // Windows may hold an executable, a runtime DLL or the working directory
    // for a short time after the last window has closed. Never kill unrelated processes.
    static bool Retryable(Exception e){
        return e is IOException || e is UnauthorizedAccessException;
    }
    static void WaitRetry(Action action,int timeoutMs,string detail){
        var watch=Stopwatch.StartNew();
        while(true){
            try{action();return;}
            catch(Exception e){
                if(!Retryable(e))throw;
                if(watch.ElapsedMilliseconds>=timeoutMs)throw new IOException(detail+"\n"+e.Message,e);
                Thread.Sleep(350);
            }
        }
    }
    static bool Within(string file,string dir){
        string path=Path.GetFullPath(dir).TrimEnd(Path.DirectorySeparatorChar)+Path.DirectorySeparatorChar;
        return Path.GetFullPath(file).StartsWith(path,StringComparison.OrdinalIgnoreCase);
    }
    static string RunningIn(string dir){
        var found=new List<string>();
        foreach(string name in new[]{"Atreyu","php","php-cgi"}){
            foreach(var p in Process.GetProcessesByName(name)){
                using(p){try{
                    if(!p.HasExited&&Within(p.MainModule.FileName,dir))found.Add(p.ProcessName+" (PID "+p.Id+")");
                }catch(System.ComponentModel.Win32Exception){}catch(InvalidOperationException){}}
            }
        }
        return String.Join(", ",found.ToArray());
    }
    // Move the entire installation atomically, retaining the old directory.
    // Stage and backup are siblings; library data is outside this transaction.
    public static string InstallInto(string target,int timeoutMs=30000){
        target=Path.GetFullPath(target).TrimEnd(Path.DirectorySeparatorChar);
        Directory.CreateDirectory(Path.GetDirectoryName(target));
        if(Within(Assembly.GetExecutingAssembly().Location,target))throw new IOException("El instalador se está ejecutando desde la carpeta que debe actualizar. Cópialo a Descargas y ejecútalo allí.");
        // A setup started by a shortcut or old app can inherit its working directory.
        if(Within(Environment.CurrentDirectory+Path.DirectorySeparatorChar+"atreyu.tmp",target))
            Environment.CurrentDirectory=Path.GetDirectoryName(target);
        string suffix=DateTime.UtcNow.ToString("yyyyMMdd-HHmmss")+"-"+Guid.NewGuid().ToString("N").Substring(0,6);
        string stage=target+".nuevo-"+suffix,old=target+".anterior-"+suffix;
        bool backed=false;
        try{
            Extract(stage);
            if(Directory.Exists(target)){
                if(!File.Exists(Path.Combine(target,"Atreyu.exe")))throw new IOException("El destino contiene otro programa. No se modificará.");
                WaitRetry(()=>{
                        string running=RunningIn(target);
                        if(running.Length>0)throw new IOException("Procesos de esta instalación aún abiertos: "+running);
                        Directory.Move(target,old);
                    },timeoutMs,"No se pudo liberar la carpeta de la versión anterior: "+target+"\nCierra Atreyu y cualquier ventana o consola situada en esa carpeta. Si el bloqueo continúa, reinicia Windows y ejecuta el instalador desde Descargas. No se ha sustituido la versión anterior.");
                backed=true;
            }
            try{
                WaitRetry(()=>Directory.Move(stage,target),timeoutMs,"No se pudo activar la nueva instalación: "+target);
            }catch(Exception activation){
                if(backed&&!Directory.Exists(target)){
                    try{WaitRetry(()=>Directory.Move(old,target),timeoutMs,"No se pudo restaurar automáticamente la carpeta anterior.");}
                    catch(Exception recovery){throw new IOException("No se pudo activar ni restaurar la instalación. La versión anterior se conserva en:\n"+old+"\nNo borres esa carpeta.\n"+recovery.Message,activation);}
                }
                throw;
            }
            return backed?old:null;
        }finally{
            // A scanner may briefly hold staged files. A cleanup failure must never
            // hide the real error or delete the previous installation.
            try{if(Directory.Exists(stage))Directory.Delete(stage,true);}catch(IOException){}catch(UnauthorizedAccessException){}
        }
    }
    static FileStream WaitLocal(){
        FileStream result=null;
        WaitRetry(()=>{result=LibraryLocation.LockLocal();},30000,"Atreyu sigue abierto o el perfil está bloqueado. Cierra la aplicación antes de actualizar.");
        return result;
    }
    static void Shortcut(string link,string target,string args){
        Type type=Type.GetTypeFromProgID("WScript.Shell");
        object shell=Activator.CreateInstance(type);object s=type.InvokeMember("CreateShortcut",BindingFlags.InvokeMethod,null,shell,new object[]{link});
        Type t=s.GetType();
        t.InvokeMember("TargetPath",BindingFlags.SetProperty,null,s,new object[]{target});
        t.InvokeMember("Arguments",BindingFlags.SetProperty,null,s,new object[]{args});
        t.InvokeMember("WorkingDirectory",BindingFlags.SetProperty,null,s,new object[]{Path.GetDirectoryName(target)});
        t.InvokeMember("Save",BindingFlags.InvokeMethod,null,s,null);
    }
    [STAThread] static int Main(string[] args){
        // Command-line extraction for verification and portable use, never replaces an existing directory.
        if(args.Length==2&&args[0]=="--extraer"){
            try{if(Directory.Exists(args[1]))throw new IOException("El destino debe ser nuevo.");Extract(args[1]);return 0;}catch(Exception e){Console.Error.WriteLine(e.Message);return 1;}
        }
        Application.EnableVisualStyles();Application.SetCompatibleTextRenderingDefault(false);
        try{
            bool upgrade=File.Exists(Path.Combine(InstallDir,"Atreyu.exe"));
            string action=upgrade?"Actualizar":"Instalar";
            using(var form=new Form()){
                form.Text="Atreyu EPUB Studio "+Version+" · Instalador";form.StartPosition=FormStartPosition.CenterScreen;form.FormBorderStyle=FormBorderStyle.FixedDialog;form.MaximizeBox=false;form.MinimizeBox=false;form.ClientSize=new Size(520,312);form.BackColor=Color.White;
                var title=new Label{Text="Atreyu EPUB Studio "+Version,Font=new Font("Segoe UI",22,FontStyle.Bold),ForeColor=Color.FromArgb(25,70,65),AutoSize=true,Location=new Point(24,22)};
                var desc=new Label{Text=(upgrade?"Se actualizarán los archivos de la aplicación.":"Se instalará la aplicación para tu usuario de Windows.")+"\n\nLa biblioteca y las credenciales se conservan. No se necesita administrador. Cierra cualquier Atreyu abierto.\n\nDestino: "+InstallDir,Location=new Point(27,80),Size=new Size(468,145),Font=new Font("Segoe UI",10)};
                var desktop=new CheckBox{Text="Crear acceso directo en el escritorio",Checked=true,Location=new Point(27,232),AutoSize=true};
                var go=new Button{Text=action,Location=new Point(263,269),Size=new Size(110,30),BackColor=Color.FromArgb(28,85,75),ForeColor=Color.White,FlatStyle=FlatStyle.Flat,DialogResult=DialogResult.OK};
                var cancel=new Button{Text="Cancelar",Location=new Point(385,269),Size=new Size(110,30),DialogResult=DialogResult.Cancel};
                form.Controls.AddRange(new Control[]{title,desc,desktop,go,cancel});form.AcceptButton=go;form.CancelButton=cancel;
                if(form.ShowDialog()!=DialogResult.OK)return 0;
                string previous=null;
                while(true){
                    try{
                        Exception failure=null;
                        using(var progress=new Form()){
                            progress.Text="Atreyu · Actualizando";progress.StartPosition=FormStartPosition.CenterScreen;
                            progress.ClientSize=new Size(500,120);progress.FormBorderStyle=FormBorderStyle.FixedDialog;
                            progress.ControlBox=false;progress.ShowInTaskbar=true;
                            progress.Controls.Add(new Label{Text="Verificando los archivos y esperando a que Windows libere la instalación anterior. No cierres el instalador.",Location=new Point(20,18),Size=new Size(460,55)});
                            progress.Controls.Add(new ProgressBar{Style=ProgressBarStyle.Marquee,Location=new Point(20,75),Size=new Size(460,20)});
                            progress.Shown+=async (sender,ev)=>{
                                try{previous=await Task.Run(()=>{using(WaitLocal())return InstallInto(InstallDir);});}
                                catch(Exception ex){failure=ex;}
                                finally{progress.Close();}
                            };
                            progress.ShowDialog();
                        }
                        if(failure!=null)throw failure;
                        break;
                    }catch(Exception error){
                        if(MessageBox.Show(error.Message+"\n\n¿Reintentar después de cerrar Atreyu?","Atreyu · Actualización",MessageBoxButtons.RetryCancel,MessageBoxIcon.Warning)!=DialogResult.Retry)return 1;
                    }
                }
                string exe=Path.Combine(InstallDir,"Atreyu.exe");
                string note="";
                try{
                    string start=Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.Programs),"Atreyu EPUB Studio");Directory.CreateDirectory(start);
                    Shortcut(Path.Combine(start,"Atreyu EPUB Studio.lnk"),exe,"");
                    Shortcut(Path.Combine(start,"Configurar biblioteca.lnk"),exe,"--biblioteca");
                    if(desktop.Checked)Shortcut(Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.DesktopDirectory),"Atreyu EPUB Studio.lnk"),exe,"");
                }catch(Exception e){note="\nNo se pudieron crear todos los accesos directos. Puedes abrir "+exe+"\n"+e.Message;}
                if(MessageBox.Show(action+" completado.\nLa biblioteca no se ha modificado."+(previous==null?"":"\nVersión anterior conservada en:\n"+previous)+note+"\n\n¿Abrir Atreyu ahora?","Atreyu",MessageBoxButtons.YesNo,MessageBoxIcon.Information)==DialogResult.Yes)Process.Start(exe);
            }
            return 0;
        }catch(Exception e){MessageBox.Show(e.Message,"Error de instalación",MessageBoxButtons.OK,MessageBoxIcon.Error);return 1;}
    }
}
