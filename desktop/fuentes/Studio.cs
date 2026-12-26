using System;
using System.IO;
using System.Net;
using System.Net.Sockets;
using System.Diagnostics;
using System.Drawing;
using System.Windows.Forms;
using System.Threading;
using System.Threading.Tasks;
using System.Runtime.InteropServices;
using Microsoft.Web.WebView2.Core;
using Microsoft.Web.WebView2.WinForms;

[assembly:System.Reflection.AssemblyTitle("Atreyu EPUB Studio")]
[assembly:System.Reflection.AssemblyProduct("Atreyu EPUB Studio · Escritorio")]
[assembly:System.Reflection.AssemblyVersion("3.0.0.6")]
class Studio : Form {
    static readonly string root = AppDomain.CurrentDomain.BaseDirectory;
    static readonly string work = LibraryLocation.Profile;
    string library,sharedLease;
    bool configureAfterClose,checkingUpdates;
    string updateAfterClose;
    readonly WebView2 web = new WebView2();
    readonly Label splash = new Label();
    readonly string token = Guid.NewGuid().ToString("N")+Guid.NewGuid().ToString("N");
    string url;
    Process server;
    IntPtr job;
    bool edits, busy, closing;
    int saving;
    FileStream single;
    [DllImport("kernel32.dll",CharSet=CharSet.Unicode)] static extern IntPtr CreateJobObject(IntPtr attr,string name);
    [DllImport("kernel32.dll")] static extern bool SetInformationJobObject(IntPtr h,int info,IntPtr data,uint size);
    [DllImport("kernel32.dll")] static extern bool AssignProcessToJobObject(IntPtr h,IntPtr proc);
    [DllImport("kernel32.dll")] static extern bool CloseHandle(IntPtr h);
    [DllImport("user32.dll")] static extern bool SetProcessDpiAwarenessContext(IntPtr context);
    [DllImport("kernel32.dll")] static extern uint SetErrorMode(uint mode);
    [STAThread] static void Main(string[] args){
        try { SetProcessDpiAwarenessContext(new IntPtr(-4)); }catch(EntryPointNotFoundException){}
        Application.EnableVisualStyles();
        Application.SetCompatibleTextRenderingDefault(false);
        try {
            if(args.Length>0&&args[0]=="--biblioteca"){using(LibraryLocation.LockLocal())if(LibraryLocation.Configure(null))MessageBox.Show("Ubicación guardada. Abre Atreyu EPUB Studio. Si usas Drive, espera a que sincronice.","Atreyu");return;}
            using(var f=new Studio()){Application.Run(f);if(!String.IsNullOrEmpty(f.updateAfterClose)){Process.Start(new ProcessStartInfo(f.updateAfterClose){WorkingDirectory=Path.GetDirectoryName(f.updateAfterClose),UseShellExecute=true});return;}if(f.configureAfterClose)using(LibraryLocation.LockLocal())if(LibraryLocation.Configure(null))MessageBox.Show("Ubicación guardada. Abre Atreyu EPUB Studio. Si usas Drive, espera a que sincronice.","Atreyu");}
        }
        catch(Exception e) { MessageBox.Show(e.Message,"Atreyu EPUB Studio"); }
    }
    Studio(){
        Text="Atreyu EPUB Studio";
        Icon=Icon.ExtractAssociatedIcon(Application.ExecutablePath);
        StartPosition=FormStartPosition.CenterScreen;
        Size=new Size(1380,900);
        MinimumSize=new Size(800,550);
        WindowState=FormWindowState.Maximized;
        BackColor=Color.FromArgb(21,40,44);
        splash.Dock=DockStyle.Fill;
        splash.Font=new Font("Georgia",23); splash.ForeColor=Color.WhiteSmoke;
        splash.TextAlign=ContentAlignment.MiddleCenter;
        splash.Text="Atreyu  /  EPUB Studio\n\nAbriendo la biblioteca…";
        web.Dock=DockStyle.Fill;
        Controls.Add(web); Controls.Add(splash); splash.BringToFront();
        Shown+=OpenStudio; FormClosing+=CheckClose;
        FormClosed+=(s,e)=>{closing=true;web.Dispose();Stop();LibraryLocation.Release(library,sharedLease);if(single!=null)single.Dispose();};
    }
    void Stop(){
        if(job!=IntPtr.Zero){CloseHandle(job);job=IntPtr.Zero;}
        if(server!=null){try{if(!server.HasExited)server.Kill();server.WaitForExit(2500);}catch{} server.Dispose();server=null;}
    }
    void CheckClose(object sender,FormClosingEventArgs e){
        if(closing || e.CloseReason==CloseReason.WindowsShutDown)return;
        if(busy||saving>0){e.Cancel=true;MessageBox.Show("Hay una operación en curso. Espera a que termine antes de salir.",Text);return;}
        if(edits)e.Cancel=MessageBox.Show("Hay cambios pendientes en el editor. ¿Salir sin guardarlos?",Text,MessageBoxButtons.YesNo,MessageBoxIcon.Warning,MessageBoxDefaultButton.Button2)!=DialogResult.Yes;
    }
    async Task StartEngine(){
        Directory.CreateDirectory(Path.Combine(work,"temp"));
        for(int attempt=0;attempt<3;attempt++){
            var probe=new TcpListener(IPAddress.Loopback,0);probe.Start();
            int port=((IPEndPoint)probe.LocalEndpoint).Port;probe.Stop();
            string host="127.0.0.1:"+port;
            url="http://"+host+"/";
            string engine=Path.Combine(root,"motor");
            string studio=Path.Combine(root,"estudio");
            var p=new ProcessStartInfo(Path.Combine(engine,"php.exe"),"-c \""+Path.Combine(engine,"php.ini")+"\" -S "+host+" -t \""+studio+"\" \""+Path.Combine(studio,"router.php")+"\"");
            p.WorkingDirectory=engine;p.UseShellExecute=false;p.CreateNoWindow=true;
            p.EnvironmentVariables["ATREYU_DIR"]=library;
            p.EnvironmentVariables["ATREYU_LOCAL_ACCESS"]="1";
            p.EnvironmentVariables["ATREYU_WINDOWS_USER"]=Environment.UserName+"@"+Environment.MachineName;
            p.EnvironmentVariables["ATREYU_SHARED"]=LibraryLocation.IsShared(library)?"1":"0";
            p.EnvironmentVariables["ATREYU_LEASE"]=sharedLease??"";
            p.EnvironmentVariables["ATREYU_SESSION_DIR"]=Path.Combine(work,"temp");
            p.EnvironmentVariables["ATREYU_KEY"]=token;
            p.EnvironmentVariables["ATREYU_HOST"]=host;
            p.EnvironmentVariables["PHP_INI_SCAN_DIR"]="";
            p.EnvironmentVariables["TEMP"]=p.EnvironmentVariables["TMP"]=Path.Combine(work,"temp");
            job=CreateJobObject(IntPtr.Zero,null);
            // JOBOBJECT_EXTENDED_LIMIT_INFORMATION, x64, kill all children on close.
            var info=Marshal.AllocHGlobal(144);
            try{
                Marshal.Copy(new byte[144],0,info,144);Marshal.WriteInt32(info,16,0x2000);
                if(job==IntPtr.Zero||!SetInformationJobObject(job,9,info,144))throw new Exception("Windows no pudo crear el grupo de procesos local.");
            }finally{Marshal.FreeHGlobal(info);}
            uint old=SetErrorMode(0x8001);
            try{server=Process.Start(p);}finally{SetErrorMode(old);}
            if(server.HasExited){Stop();continue;}
            if(!AssignProcessToJobObject(job,server.Handle))throw new Exception("No se pudo vincular el motor a la ventana de Atreyu.");
            for(int i=0;i<60;i++){
                await Task.Delay(100);
                if(closing)return;
                if(server.HasExited)break;
                try{
                    var r=(HttpWebRequest)WebRequest.Create(url+"ready");
                    r.Proxy=null;r.Headers["X-Atreyu"]=token;r.Timeout=750;
                    using(var res=r.GetResponse())using(var rd=new StreamReader(res.GetResponseStream())){
                        if(rd.ReadToEnd()=="Atreyu-ready")return;
                    }
                }catch(WebException){}
            }
            Stop();
        }
        throw new Exception("No se pudo iniciar el motor local. Comprueba que has extraído todo el ZIP y que tienes Microsoft Visual C++ x64. Consulta la guía de inicio.");
    }
    async void CheckUpdates(bool interactive){
        if(checkingUpdates||closing)return;
        checkingUpdates=true;
        try{
            var latest=await Task.Run(()=>Updater.CheckAvailable(System.Reflection.Assembly.GetExecutingAssembly().GetName().Version,interactive));
            if(closing)return;
            if(latest==null){if(interactive)MessageBox.Show("No hay una versión más reciente para el canal consultado.",Text);return;}
            if(MessageBox.Show("Nueva versión "+latest.DisplayVersion+(latest.Candidate>0?" (candidata de pruebas, no estable)":"")+".\n"+latest.Notes+"\n\n¿Descargar y verificar el instalador? La instalación se realiza tras cerrar Atreyu. Los datos se conservan.",Text,MessageBoxButtons.YesNo,MessageBoxIcon.Information,MessageBoxDefaultButton.Button2)!=DialogResult.Yes)return;
            var path=await Task.Run(()=>Updater.Download(latest));if(closing)return;
            if(MessageBox.Show("Descarga verificada mediante SHA-256. ¿Cerrar Atreyu y ejecutar el instalador ahora? Guarda los cambios antes de continuar.",Text,MessageBoxButtons.YesNo,MessageBoxIcon.Question,MessageBoxDefaultButton.Button2)==DialogResult.Yes){updateAfterClose=path;Close();if(!closing)updateAfterClose=null;}
        }catch(Exception e){if(interactive&&!closing)MessageBox.Show("No se pudo consultar o descargar la actualización.\n"+e.Message,Text,MessageBoxButtons.OK,MessageBoxIcon.Warning);}
        finally{checkingUpdates=false;}
    }
    async void OpenStudio(object sender,EventArgs args){
        try{
            Directory.CreateDirectory(work);
            single=LibraryLocation.LockLocal();
            library=LibraryLocation.Current();
            if(LibraryLocation.IsShared(library)){
                if(MessageBox.Show("Biblioteca compartida:\n"+library+"\n\nComprueba que Drive terminó de sincronizar y que Atreyu está cerrado en todos los demás equipos. No se admite edición simultánea. ¿Continuar?","Atreyu",MessageBoxButtons.YesNo,MessageBoxIcon.Warning,MessageBoxDefaultButton.Button2)!=DialogResult.Yes){Close();return;}
                sharedLease=LibraryLocation.Acquire(library);
            }
            await StartEngine(); if(closing)return;
            var env=await CoreWebView2Environment.CreateAsync(null,Path.Combine(work,"visor"),new CoreWebView2EnvironmentOptions(null,"es-ES"));
            await web.EnsureCoreWebView2Async(env); if(closing)return;
            var c=web.CoreWebView2;
            c.Settings.AreDevToolsEnabled=false;c.Settings.AreBrowserAcceleratorKeysEnabled=false;
            c.Settings.IsStatusBarEnabled=false;c.Settings.IsPasswordAutosaveEnabled=false;
            c.Settings.IsGeneralAutofillEnabled=false;c.Settings.AreDefaultContextMenusEnabled=false;
            c.Settings.AreHostObjectsAllowed=false;
            c.Settings.IsSwipeNavigationEnabled=false;
            c.Settings.IsZoomControlEnabled=false;
            c.AddWebResourceRequestedFilter(url+"*",CoreWebView2WebResourceContext.All);
            c.WebResourceRequested+=(s,e)=>{if(e.Request.Uri.StartsWith(url,StringComparison.Ordinal))e.Request.Headers.SetHeader("X-Atreyu",token);};
            c.NavigationStarting+=(s,e)=>{if(!e.Uri.StartsWith(url,StringComparison.Ordinal)&&!e.Uri.StartsWith("blob:"+url,StringComparison.Ordinal))e.Cancel=true;};
            c.NewWindowRequested+=(s,e)=>{e.Handled=true;Uri u;if(Uri.TryCreate(e.Uri,UriKind.Absolute,out u)&&u.Scheme=="https"&&MessageBox.Show("¿Abrir en el navegador?\n"+u.AbsoluteUri,Text,MessageBoxButtons.YesNo)==DialogResult.Yes)Process.Start(new ProcessStartInfo(u.AbsoluteUri){UseShellExecute=true});};
            c.WebMessageReceived+=(s,e)=>{
                if(!e.Source.StartsWith(url,StringComparison.Ordinal))return;
                switch(e.TryGetWebMessageAsString()){
                case "dirty":edits=true;break;case "clean":edits=false;break;
                case "busy":busy=true;break;case "idle":busy=false;break;
                case "close":Close();break;
                case "check-updates":CheckUpdates(true);break;
                case "configure-library":if(!busy&&saving==0&&MessageBox.Show("Se cerrará Atreyu para cambiar la ubicación de la biblioteca. ¿Continuar?",Text,MessageBoxButtons.YesNo)==DialogResult.Yes){configureAfterClose=true;Close();if(!closing)configureAfterClose=false;}break;
                case "folder":Process.Start("explorer.exe","\""+Path.Combine(library,"storage")+"\"");break;
                }
            };
            c.DownloadStarting+=(s,e)=>{
                var def=e.GetDeferral();e.Handled=true;saving++;
                BeginInvoke(new Action(()=>{
                    try{
                        using(var dlg=new SaveFileDialog()){
                            dlg.FileName=Path.GetFileName(e.ResultFilePath);dlg.Title="Guardar una copia · Atreyu";dlg.RestoreDirectory=true;
                            if(dlg.ShowDialog(this)!=DialogResult.OK){e.Cancel=true;saving--;return;}
                            e.ResultFilePath=dlg.FileName;
                            var op=e.DownloadOperation;bool ended=false;
                            op.StateChanged+=(o,a)=>{
                                if(ended||op.State==CoreWebView2DownloadState.InProgress)return;
                                ended=true;saving--;
                                bool ok=op.State==CoreWebView2DownloadState.Completed;
                                if(!closing)c.PostWebMessageAsString(ok?"saved":"failed");
                            };
                        }
                    }catch(Exception err){e.Cancel=true;saving--;MessageBox.Show(err.Message,Text);}
                    finally{def.Complete();}
                }));
            };
            c.NavigationCompleted+=(s,e)=>{
                if(!e.IsSuccess && splash.Visible){
                    splash.Text="No se pudo abrir la biblioteca. Cierra y vuelve a abrir Atreyu.";
                    return;
                }
                splash.Visible=false;web.Focus();
            };
            c.Navigate(url);
            CheckUpdates(false);
        }catch(Exception ex){
            if(closing)return;
            string msg=ex is WebView2RuntimeNotFoundException?"Falta Microsoft Edge WebView2 Runtime. Consulta la guía de inicio.":ex.Message;
            MessageBox.Show(msg,Text,MessageBoxButtons.OK,MessageBoxIcon.Error);Close();
        }
    }
}
