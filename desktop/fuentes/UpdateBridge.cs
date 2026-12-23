using System;
using System.Diagnostics;
using System.Drawing;
using System.IO;
using System.Threading.Tasks;
using System.Windows.Forms;
[assembly:System.Reflection.AssemblyTitle("Atreyu EPUB Studio - puente de actualización 2.2.3")]
[assembly:System.Reflection.AssemblyVersion("2.2.3.0")]
// This executable is the stable updater bridge, not an installed 3.0 release.
static class UpdateBridge {
    static readonly Version Legacy=new Version(2,2,2,0);
    [STAThread] static int Main(string[] args){
        // CI probe fetches and verifies the candidate, never launches its installer.
        if(args.Length==1&&args[0]=="--probe"){
            try{var r=Updater.CheckPreview(Legacy);if(r==null||r.Candidate<=0)return 2;string file=Updater.Download(r);return File.Exists(file)?0:3;}
            catch{return 4;}
        }
        Application.EnableVisualStyles();Application.SetCompatibleTextRenderingDefault(false);
        using(var form=new Form()){
            form.Text="Atreyu · Actualizador 2.2.3";form.StartPosition=FormStartPosition.CenterScreen;
            form.ClientSize=new Size(540,230);form.FormBorderStyle=FormBorderStyle.FixedDialog;form.MaximizeBox=false;form.MinimizeBox=false;
            var title=new Label{Text="Actualizar Atreyu EPUB Studio",Font=new Font("Segoe UI",18,FontStyle.Bold),Location=new Point(24,22),Size=new Size(490,36)};
            var status=new Label{Text="Este puente no cambia tu instalación 2.2.x. Consulta la versión candidata 3.0 y decide si quieres instalarla.",Location=new Point(24,72),Size=new Size(490,92),Font=new Font("Segoe UI",10)};
            var go=new Button{Text="Buscar versión 3.0",Location=new Point(24,177),Size=new Size(220,34)};
            var close=new Button{Text="Cancelar",Location=new Point(390,177),Size=new Size(120,34)};
            form.Controls.AddRange(new Control[]{title,status,go,close});close.Click+=(s,e)=>form.Close();
            go.Click+=async(s,e)=>{
                go.Enabled=false;close.Enabled=false;form.ControlBox=false;
                try{
                    status.Text="Buscando la publicación en GitHub…";
                    var r=await Task.Run(()=>Updater.CheckPreview(Legacy));
                    if(r==null){status.Text="Todavía no hay una candidata más reciente. Tu instalación 2.2.x permanece intacta.";return;}
                    if(MessageBox.Show(form,"Disponible: "+r.DisplayVersion+". Es una versión candidata de pruebas, no estable.\n\n"+r.Notes+"\n\n¿Descargar y verificar el instalador? Tu biblioteca no se modifica durante la descarga.",form.Text,MessageBoxButtons.YesNo,MessageBoxIcon.Question,MessageBoxDefaultButton.Button2)!=DialogResult.Yes){status.Text="Operación cancelada; no se ha cambiado tu instalación.";return;}
                    status.Text="Descargando y verificando SHA-256. Espera a que termine…";
                    var path=await Task.Run(()=>Updater.Download(r));
                    status.Text="Descarga verificada: "+r.DisplayVersion+".";
                    if(MessageBox.Show(form,"El instalador coincide con su SHA-256. ¿Abrir ahora el instalador de Atreyu? Cierra todas las ventanas de la versión anterior; el instalador conservará la biblioteca y la instalación anterior.",form.Text,MessageBoxButtons.YesNo,MessageBoxIcon.Question,MessageBoxDefaultButton.Button2)==DialogResult.Yes){
                        Process.Start(path);form.Close();
                    }else status.Text="Instalador guardado en:\n"+path;
                }catch(Exception ex){status.Text="No se pudo completar la actualización. Tu instalación sigue intacta.";MessageBox.Show(form,ex.Message,form.Text,MessageBoxButtons.OK,MessageBoxIcon.Warning);}
                finally{if(!form.IsDisposed){go.Enabled=true;close.Enabled=true;form.ControlBox=true;}}
            };
            Application.Run(form);
        }
        return 0;
    }
}
