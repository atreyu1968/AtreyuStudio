using System;
using System.IO;
using System.Security.Cryptography;
using System.Text;
using System.Windows.Forms;

static class LibraryLocation {
    public static readonly string Profile=Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData),"Atreyu","EPUB Studio");
    static readonly string Config=Path.Combine(Profile,"library-location.txt");
    public const string LeaseName="ATREYU-BIBLIOTECA-EN-USO.txt";
    public static string Database(string root){return Path.Combine(root,"storage","database.json");}
    public static bool IsShared(string root){return !Same(root,Profile);}
    static bool Same(string a,string b){return String.Equals(Path.GetFullPath(a).TrimEnd(new char[] { Path.DirectorySeparatorChar }),Path.GetFullPath(b).TrimEnd(new char[] { Path.DirectorySeparatorChar }),StringComparison.OrdinalIgnoreCase);}
    public static string Current(){
        if(!File.Exists(Config))return Profile;
        string path=File.ReadAllText(Config,Encoding.UTF8).Trim();
        if(String.IsNullOrWhiteSpace(path)||!Path.IsPathRooted(path))throw new IOException("La ubicación de biblioteca no es válida.");
        path=Path.GetFullPath(path);
        if(!Same(path,Profile)&&(!Directory.Exists(path)||!File.Exists(Database(path))))throw new IOException("La biblioteca compartida no está disponible o no ha terminado de sincronizarse. No se creará otra biblioteca vacía. Comprueba Google Drive y abre Configurar biblioteca desde Inicio.");
        return path;
    }
    static void WriteConfig(string path){
        Directory.CreateDirectory(Profile);
        string tmp=Config+".new";
        File.WriteAllText(tmp,path,new UTF8Encoding(false));
        if(File.Exists(Config))File.Replace(tmp,Config,null);else File.Move(tmp,Config);
    }
    public static FileStream LockLocal(){
        Directory.CreateDirectory(Profile);
        try{return new FileStream(Path.Combine(Profile,"studio.lock"),FileMode.OpenOrCreate,FileAccess.ReadWrite,FileShare.None);}
        catch(IOException){throw new IOException("Atreyu está abierto o la biblioteca está bloqueada. Cierra la aplicación antes de continuar.");}
    }
    static string Hash(string path){using(var s=File.OpenRead(path))using(var h=SHA256.Create())return Convert.ToBase64String(h.ComputeHash(s));}
    static void CopyDir(string src,string dest){
        Directory.CreateDirectory(dest);
        foreach(string f in Directory.GetFiles(src)){
            var attr=File.GetAttributes(f);
            if((attr&FileAttributes.ReparsePoint)!=0)throw new IOException("Hay un enlace o un archivo virtual en la biblioteca: "+f+". Haz que todos los archivos estén disponibles sin conexión.");
            string d=Path.Combine(dest,Path.GetFileName(f));File.Copy(f,d,false);
            if(Hash(f)!=Hash(d))throw new IOException("No se pudo verificar la copia de "+Path.GetFileName(f));
        }
        foreach(string sub in Directory.GetDirectories(src)){
            if((File.GetAttributes(sub)&FileAttributes.ReparsePoint)!=0)throw new IOException("La biblioteca contiene un enlace de carpeta.");
            CopyDir(sub,Path.Combine(dest,Path.GetFileName(sub)));
        }
    }
    public static void CopyStorage(string source,string target){
        if(!File.Exists(Database(source)))throw new IOException("No hay una biblioteca de origen que copiar. Crea primero tu cuenta y guarda la biblioteca local.");
        var storage=Path.Combine(target,"storage");
        if(Directory.Exists(storage)||File.Exists(storage))throw new IOException("La carpeta de destino ya contiene datos. No se sobrescribirá.");
        var stage=Path.Combine(target,"atreyu-copia-"+Guid.NewGuid().ToString("N"));
        try{
            CopyDir(Path.Combine(source,"storage"),stage);
            if(!File.Exists(Path.Combine(stage,"database.json")))throw new IOException("Copia incompleta.");
            Directory.Move(stage,storage);
        }finally{if(Directory.Exists(stage))Directory.Delete(stage,true);}
    }
    public static bool Configure(IWin32Window owner){
        string old=Profile;bool sourceAvailable=true;
        try{old=Current();}catch(IOException){sourceAvailable=false;}
        using(var dialog=new FolderBrowserDialog()){
            dialog.Description="Selecciona la carpeta raíz de tu biblioteca (contiene storage), preferiblemente una carpeta replicada por Google Drive.";
            dialog.ShowNewFolderButton=true;
            if(Directory.Exists(old))dialog.SelectedPath=old;
            if(dialog.ShowDialog(owner)!=DialogResult.OK)return false;
            string target=Path.GetFullPath(dialog.SelectedPath);
            if(Same(target,old)&&File.Exists(Database(target))){WriteConfig(target);return true;}
            string srcStorage=Path.GetFullPath(Path.Combine(old,"storage")).TrimEnd(new char[] { Path.DirectorySeparatorChar })+Path.DirectorySeparatorChar;
            if((target.TrimEnd(new char[] { Path.DirectorySeparatorChar })+Path.DirectorySeparatorChar).StartsWith(srcStorage,StringComparison.OrdinalIgnoreCase))throw new IOException("Selecciona la carpeta raíz, no storage ni una subcarpeta.");
            if(File.Exists(Path.Combine(target,"database.json")))throw new IOException("Has seleccionado storage. Selecciona la carpeta que lo contiene.");
            if(File.Exists(Database(target))){
                if(MessageBox.Show(owner,"Se abrirá la biblioteca existente en:\n"+target+"\nNo se fusionarán los datos ni se sobrescribirá tu biblioteca anterior. Comprueba que Drive ha terminado de sincronizar. ¿Continuar?","Atreyu · Biblioteca",MessageBoxButtons.YesNo,MessageBoxIcon.Question,MessageBoxDefaultButton.Button2)!=DialogResult.Yes)return false;
            }else{
                if(!sourceAvailable)throw new IOException("La biblioteca anterior no está disponible. Selecciona una biblioteca existente cuando Drive termine de sincronizar.");
                if(Directory.Exists(Path.Combine(target,"storage")))throw new IOException("La carpeta contiene storage pero no database.json. Espera a que termine la sincronización. No se tocarán esos datos.");
                if(MessageBox.Show(owner,"Se copiará la biblioteca actual a:\n"+target+"\nSe verificará cada archivo y se conservará el original. Si es Drive, espera a que se sincronice completamente antes de abrirla en otro equipo. ¿Continuar?","Atreyu · Biblioteca",MessageBoxButtons.YesNo,MessageBoxIcon.Question,MessageBoxDefaultButton.Button2)!=DialogResult.Yes)return false;
                string lease=null;try{lease=Acquire(old);CopyStorage(old,target);}finally{Release(old,lease);}
            }
            WriteConfig(target);return true;
        }
    }
    public static string Acquire(string root){
        if(!IsShared(root))return null;
        string storage=Path.Combine(root,"storage");
        if(!File.Exists(Database(root)))throw new IOException("La biblioteca compartida no está disponible.");
        foreach(string f in Directory.GetFiles(storage,"database*.json"))if(!String.Equals(Path.GetFileName(f),"database.json",StringComparison.OrdinalIgnoreCase))throw new IOException("Se detectó una posible copia en conflicto de database.json. No se abrirá la biblioteca. Conserva los archivos y revisa Drive.");
        foreach(string f in Directory.GetFiles(root,"ATREYU-BIBLIOTECA-EN-USO*"))throw new IOException("La biblioteca compartida figura en uso o tiene un aviso de conflicto:\n"+f+"\nCierra Atreyu en el otro equipo y espera a que Drive sincronice. Si hubo un cierre anormal, comprueba que ningún equipo está abierto antes de retirar manualmente el aviso.");
        string token=Guid.NewGuid().ToString("N");
        string path=Path.Combine(root,LeaseName);
        using(var f=new FileStream(path,FileMode.CreateNew,FileAccess.Write,FileShare.Read))
        using(var w=new StreamWriter(f,new UTF8Encoding(false))){w.WriteLine(token);w.WriteLine(Environment.MachineName);w.WriteLine(DateTime.UtcNow.ToString("o"));}
        return token;
    }
    public static void Release(string root,string token){
        if(token==null)return;
        string p=Path.Combine(root,LeaseName);
        try{if(File.Exists(p)){string value=File.ReadAllText(p);if(value.StartsWith(token+"\n")||value.StartsWith(token+"\r\n"))File.Delete(p);}}catch(IOException){}
    }
}
