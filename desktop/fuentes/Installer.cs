using System;
using System.IO;
using System.IO.Compression;
using System.Reflection;
using System.Security.Cryptography;
using System.Windows.Forms;
using System.Diagnostics;
using System.Drawing;
using System.Collections.Generic;

[assembly:AssemblyTitle("Atreyu EPUB Studio - Instalador y actualizador")]
[assembly:AssemblyVersion("3.0.0.4")]
static class Installer {
    public static readonly string InstallDir=Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData),"Programs","Atreyu EPUB Studio");
    const string Version="3.0.0 RC1";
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
    public static string InstallInto(string target){
        Directory.CreateDirectory(Path.GetDirectoryName(target));
        string suffix=DateTime.UtcNow.ToString("yyyyMMdd-HHmmss")+"-"+Guid.NewGuid().ToString("N").Substring(0,6);
        string stage=target+".nuevo-"+suffix,old=target+".anterior-"+suffix;
        bool backed=false;
        try{
            Extract(stage);
            if(Directory.Exists(target)){
                if(!File.Exists(Path.Combine(target,"Atreyu.exe")))throw new IOException("El destino contiene otro programa. No se modificará.");
                Directory.Move(target,old);backed=true;
            }
            try{Directory.Move(stage,target);}catch{if(backed&&!Directory.Exists(target))Directory.Move(old,target);throw;}
            return backed?old:null;
        }finally{if(Directory.Exists(stage))Directory.Delete(stage,true);}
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
                string previous;using(LibraryLocation.LockLocal())previous=InstallInto(InstallDir);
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
